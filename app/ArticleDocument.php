<?php

namespace App;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ArticleDocument
{
    public static function validate(string $json, string $articleId): array
    {
        if (strlen($json) > 100000) {
            self::invalid();
        }
        $document = json_decode($json, true, 20);
        if (! is_array($document) || ! isset($document['blocks']) || ! is_array($document['blocks'])
            || ! array_is_list($document['blocks']) || count($document['blocks']) > 100) {
            self::invalid();
        }

        $blocks = [];
        foreach ($document['blocks'] as $block) {
            if (! is_array($block)) {
                self::invalid();
            }
            $type = $block['type'] ?? null;
            if (in_array($type, ['paragraph', 'heading'], true)) {
                if (! is_string($block['text'] ?? null) || strlen($block['text']) > 10000) {
                    self::invalid();
                }
                if ($type === 'heading' && ! in_array($block['level'] ?? null, [2, 3], true)) {
                    self::invalid();
                }
                $blocks[] = $type === 'heading'
                    ? ['type' => 'heading', 'level' => $block['level'], 'text' => $block['text']]
                    : ['type' => 'paragraph', 'text' => $block['text']];
            } elseif ($type === 'table') {
                $headers = $block['headers'] ?? null;
                $rows = $block['rows'] ?? null;
                if (! is_array($headers) || ! array_is_list($headers) || count($headers) < 2 || count($headers) > 8
                    || ! is_array($rows) || ! array_is_list($rows) || count($rows) > 40) {
                    self::invalid();
                }
                foreach (array_merge([$headers], $rows) as $row) {
                    if (! is_array($row) || ! array_is_list($row) || count($row) !== count($headers)) {
                        self::invalid();
                    }
                    foreach ($row as $cell) {
                        if (! is_string($cell) || strlen($cell) > 500) {
                            self::invalid();
                        }
                    }
                }
                $blocks[] = ['type' => 'table', 'headers' => $headers, 'rows' => $rows];
            } elseif ($type === 'image') {
                $file = $block['file'] ?? null;
                $alt = is_string($block['alt'] ?? null) ? trim($block['alt']) : '';
                $caption = $block['caption'] ?? '';
                if (! is_string($file) || ! preg_match('/\A[0-9a-f-]{36}\.webp\z/i', $file)
                    || ! Storage::disk('local')->exists("article-media/{$articleId}/{$file}")
                    || strlen($alt) > 255
                    || ! is_string($caption) || strlen($caption) > 500) {
                    self::invalid();
                }
                // The admin no longer types alt text manually; derive it so the <img> still
                // has one for accessibility and SEO, instead of leaving it empty.
                if ($alt === '') {
                    $alt = trim($caption) !== '' ? Str::limit(trim($caption), 255, '') : 'Gambar artikel';
                }
                $blocks[] = ['type' => 'image', 'file' => $file, 'alt' => $alt, 'caption' => $caption];
            } else {
                self::invalid();
            }
        }

        return $blocks;
    }

    public static function plainText(array $blocks): string
    {
        $lines = [];
        foreach ($blocks as $block) {
            if (isset($block['text'])) {
                $lines[] = self::stripInlineMarkup((string) $block['text']);
            } elseif ($block['type'] === 'table') {
                $lines[] = implode(' ', $block['headers']);
                foreach ($block['rows'] as $row) {
                    $lines[] = implode(' ', $row);
                }
            } elseif ($block['type'] === 'image') {
                $lines[] = $block['caption'];
            }
        }

        return trim(implode("\n", $lines));
    }

    public static function imageNames(?string $json): array
    {
        $document = $json ? json_decode($json, true, 20) : null;
        if (! is_array($document) || ! is_array($document['blocks'] ?? null)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn ($block) => is_array($block) && ($block['type'] ?? null) === 'image'
                && is_string($block['file'] ?? null) && preg_match('/\A[0-9a-f-]{36}\.webp\z/i', $block['file'])
                    ? $block['file'] : null,
            $document['blocks']
        )));
    }

    public static function render(?string $json, string $slug): HtmlString
    {
        $document = $json ? json_decode($json, true, 20) : null;
        $html = '';
        foreach (is_array($document['blocks'] ?? null) ? $document['blocks'] : [] as $block) {
            if (! is_array($block)) {
                continue;
            }
            if (($block['type'] ?? null) === 'paragraph') {
                $html .= self::renderParagraph((string) ($block['text'] ?? ''));
            } elseif (($block['type'] ?? null) === 'heading' && in_array($block['level'] ?? null, [2, 3], true)) {
                $level = $block['level'];
                $html .= "<h{$level}>".self::renderInlineLinks(e((string) ($block['text'] ?? '')))."</h{$level}>";
            } elseif (($block['type'] ?? null) === 'table' && is_array($block['headers'] ?? null)
                && is_array($block['rows'] ?? null)) {
                $html .= '<div class="article-table-scroll"><table><thead><tr>';
                foreach ($block['headers'] as $cell) {
                    $html .= '<th scope="col">'.e((string) $cell).'</th>';
                }
                $html .= '</tr></thead><tbody>';
                foreach ($block['rows'] as $row) {
                    if (! is_array($row)) {
                        continue;
                    }
                    $html .= '<tr>';
                    foreach ($row as $cell) {
                        $html .= '<td>'.e((string) $cell).'</td>';
                    }
                    $html .= '</tr>';
                }
                $html .= '</tbody></table></div>';
            } elseif (($block['type'] ?? null) === 'image'
                && is_string($block['file'] ?? null)
                && preg_match('/\A[0-9a-f-]{36}\.webp\z/i', $block['file'])) {
                $url = route('articles.image', ['slug' => $slug, 'image' => $block['file']]);
                $html .= '<figure><img src="'.e($url).'" alt="'.e((string) ($block['alt'] ?? '')).'" loading="lazy">';
                if (! empty($block['caption'])) {
                    $html .= '<figcaption>'.e((string) $block['caption']).'</figcaption>';
                }
                $html .= '</figure>';
            }
        }

        return new HtmlString($html);
    }

    // A paragraph's lines are auto-detected as a bullet/numbered list (e.g. pasted from
    // another document) and rendered as an indented <ul>/<ol>; plain lines stay a <p>.
    public static function renderParagraph(string $text): string
    {
        $lines = preg_split('/\r\n|\r|\n/', $text) ?: [];
        $html = '';
        $mode = null; // null|'p'|'ul'|'ol'
        $buffer = [];

        $flush = function () use (&$html, &$mode, &$buffer): void {
            if ($buffer === []) {
                return;
            }
            if ($mode === 'p') {
                // Drop stray leading/trailing blank lines (e.g. from pasted text) so they
                // don't render as an empty <br> and throw off the gap after a heading.
                while ($buffer !== [] && trim($buffer[0]) === '') {
                    array_shift($buffer);
                }
                while ($buffer !== [] && trim(end($buffer)) === '') {
                    array_pop($buffer);
                }
                if ($buffer !== []) {
                    $html .= '<p>'.self::renderInlineLinks(nl2br(e(implode("\n", $buffer)))).'</p>';
                }
            } else {
                $html .= "<{$mode}>";
                foreach ($buffer as $item) {
                    $html .= '<li>'.self::renderInlineLinks(e($item)).'</li>';
                }
                $html .= "</{$mode}>";
            }
            $buffer = [];
        };

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if (preg_match('/^[-*•]\s+(.+)$/u', $trimmed, $m)) {
                if ($mode !== 'ul') {
                    $flush();
                    $mode = 'ul';
                }
                $buffer[] = $m[1];
            } elseif (preg_match('/^\d+[.)]\s+(.+)$/u', $trimmed, $m)) {
                if ($mode !== 'ol') {
                    $flush();
                    $mode = 'ol';
                }
                $buffer[] = $m[1];
            } else {
                if ($mode !== 'p') {
                    $flush();
                    $mode = 'p';
                }
                $buffer[] = $line;
            }
        }
        $flush();

        return $html;
    }

    public static function renderInlineLinks(string $escapedHtml): string
    {
        // Simple inline markers applied on already-escaped text: **bold**, *italic*, __underline__.
        $html = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $escapedHtml);
        $html = preg_replace('/\*([^*\n]+)\*/', '<em>$1</em>', $html);
        $html = preg_replace('/__(.+?)__/s', '<u>$1</u>', $html);

        return preg_replace_callback('/\[([^\]]+)\]\(((?:https?:\/\/|\/|mailto:)(?:[^\s()\"\'<>]+|\([^\s()\"\'<>]*\))+)\)/i', function (array $matches): string {
            $text = $matches[1];
            $url = $matches[2];
            $isExternal = str_starts_with($url, 'http://') || str_starts_with($url, 'https://');
            $target = $isExternal ? ' target="_blank" rel="noopener noreferrer"' : '';

            return '<a href="'.e($url).'"'.$target.' class="text-[var(--jobseeker-primary)] underline underline-offset-2 hover:text-[var(--jobseeker-primary-dark)] focus-visible:rounded-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--jobseeker-accent)]">'.$text.'</a>';
        }, $html);
    }

    // Strips the **bold**/*italic*/__underline__/[text](url) markers used in paragraph and
    // heading text, for contexts that need plain text (search content, table of contents).
    public static function stripInlineMarkup(string $text): string
    {
        $text = preg_replace('/\[([^\]]+)\]\((?:[^\s()]+|\([^\s()]*\))+\)/', '$1', $text);
        $text = preg_replace('/\*\*(.+?)\*\*/s', '$1', $text);
        $text = preg_replace('/\*([^*\n]+)\*/', '$1', $text);

        return preg_replace('/__(.+?)__/s', '$1', $text);
    }

    private static function invalid(): never
    {
        throw ValidationException::withMessages(['body_json' => 'Isi artikel memiliki blok yang tidak valid. Periksa kembali tabel dan gambar.']);
    }
}
