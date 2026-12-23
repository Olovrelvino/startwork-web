@extends('layouts.public')

@section('title', $article->title)
@section('description', $article->excerpt ?: \Illuminate\Support\Str::limit(strip_tags($article->content), 160))

@section('content')
    <article class="mx-auto max-w-5xl px-5 py-10 sm:px-8 sm:py-14">
        <a href="{{ route('articles.index') }}" class="text-sm font-semibold text-[var(--jobseeker-primary)] underline-offset-4 hover:underline focus-visible:rounded-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--jobseeker-accent)]">← Kembali ke artikel</a>
        <header class="mt-8 border-b border-slate-200 pb-8">
            <div class="flex flex-wrap items-center gap-2 text-xs font-bold uppercase tracking-wider text-[var(--jobseeker-primary)]">
                <time datetime="{{ \Illuminate\Support\Carbon::parse($article->published_at)->toDateString() }}">{{ \Illuminate\Support\Carbon::parse($article->published_at)->translatedFormat('d F Y') }}</time>
                <span aria-hidden="true">•</span>
                <span class="normal-case tracking-normal text-slate-500">Written by {{ $article->author_name }}</span>
            </div>
            <h1 data-article-reveal class="mt-3 break-words text-3xl font-bold leading-tight tracking-tight sm:text-5xl">{{ $article->title }}</h1>
            <div class="mt-4 flex flex-wrap items-center gap-4 text-sm text-slate-500">
                <span class="inline-flex items-center gap-1.5">
                    <svg class="h-4 w-4 text-slate-400" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9" /><path d="M12 7v5l3.5 2" /></svg>
                    {{ $readingMinutes }} menit baca
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <svg class="h-4 w-4 text-slate-400" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 4h7l4 4v12H7z" /><path d="M14 4v4h4M9 13h6M9 16.5h6" /></svg>
                    {{ number_format($wordCount, 0, ',', '.') }} kata
                </span>
            </div>

            @php
                $hasHeadings = !empty($headings);
            @endphp
            <div
                x-data="{
                    open: true,
                    query: '',
                    headings: {{ Js::from($headings ?? []) }},
                    filteredHeadings() {
                        const q = this.query.trim().toLowerCase();
                        return q === '' ? this.headings : this.headings.filter((h) => h.text.toLowerCase().includes(q));
                    },
                    init() {
                        this.$nextTick(() => {
                            const container = document.querySelector('[data-article-content]');
                            if (!container) return;
                            const h2Elements = container.querySelectorAll('h2');
                            if (this.headings.length === 0 && h2Elements.length > 0) {
                                this.headings = Array.from(h2Elements).map((h2, idx) => {
                                    const slug = h2.textContent
                                        .toLowerCase()
                                        .trim()
                                        .replace(/[^\w\s-]/g, '')
                                        .replace(/[\s_-]+/g, '-')
                                        .replace(/^-+|-+$/g, '');
                                    return {
                                        id: slug ? 'section-' + slug : 'section-' + (idx + 1),
                                        text: h2.textContent.trim(),
                                    };
                                });
                            }
                            h2Elements.forEach((h2, idx) => {
                                if (this.headings && this.headings[idx]) {
                                    h2.id = this.headings[idx].id;
                                }
                            });
                        });
                    }
                }"
                x-show="headings && headings.length > 0"
                @if(!$hasHeadings) style="display: none;" @endif
                class="mt-6"
            >
                <div class="relative" @click.outside="query = ''">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="7" /><path d="m20 20-3.5-3.5" /></svg>
                    <input
                        type="search"
                        x-model="query"
                        placeholder="Cari topik dalam artikel ini..."
                        class="w-full rounded-lg border border-slate-200 bg-white py-2.5 pl-9 pr-3 text-sm text-slate-700 placeholder:text-slate-400 focus:border-[var(--jobseeker-accent)] focus:outline-none focus:ring-1 focus:ring-[var(--jobseeker-accent)]"
                        aria-label="Cari topik dalam artikel ini"
                    >
                    {{-- Pratinjau hasil pencarian: terpisah dari Daftar Isi, Daftar Isi sendiri tidak berubah. --}}
                    <div
                        x-show="query.trim() !== ''"
                        class="absolute inset-x-0 top-full z-20 mt-2 max-h-72 overflow-y-auto rounded-xl border border-slate-200 bg-white p-2 shadow-lg"
                    >
                        <template x-for="(item, idx) in filteredHeadings()" :key="item.id || idx">
                            <a
                                :href="'#' + item.id"
                                @click="query = ''"
                                class="group flex items-start gap-3 rounded-lg px-3 py-2.5 text-sm text-slate-700 transition-colors hover:bg-slate-100 hover:text-[var(--jobseeker-primary)]"
                            >
                                <span class="shrink-0 font-semibold text-slate-400 group-hover:text-[var(--jobseeker-accent)]" x-text="(idx + 1) + '.'"></span>
                                <span class="flex-1 leading-relaxed" x-text="item.text"></span>
                            </a>
                        </template>
                        <p x-show="filteredHeadings().length === 0" class="px-3 py-2.5 text-sm text-slate-400">Topik tidak ditemukan.</p>
                    </div>
                </div>
                <nav class="mt-3 rounded-xl border border-slate-200 bg-white p-5 transition-colors duration-200 hover:bg-slate-50 sm:p-6" aria-label="Daftar Isi">
                <div
                    @click="open = !open"
                    @keydown.enter.prevent="open = !open"
                    @keydown.space.prevent="open = !open"
                    role="button"
                    tabindex="0"
                    :aria-expanded="open.toString()"
                    :aria-label="open ? 'Tutup daftar isi' : 'Buka daftar isi'"
                    :title="open ? 'Tutup daftar isi' : 'Buka daftar isi'"
                    class="flex cursor-pointer items-center justify-between gap-3 border-b border-slate-100 pb-2.5 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--jobseeker-accent)]"
                >
                    <h2 class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-[var(--jobseeker-primary)]">
                        <svg class="h-4 w-4 text-[var(--jobseeker-accent)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                            <line x1="8" y1="6" x2="21" y2="6"></line>
                            <line x1="8" y1="12" x2="21" y2="12"></line>
                            <line x1="8" y1="18" x2="21" y2="18"></line>
                            <line x1="3" y1="6" x2="3.01" y2="6"></line>
                            <line x1="3" y1="12" x2="3.01" y2="12"></line>
                            <line x1="3" y1="18" x2="3.01" y2="18"></line>
                        </svg>
                        <span>Daftar Isi</span>
                    </h2>
                    <span class="flex shrink-0 items-center gap-2">
                        <span class="text-xs font-semibold text-slate-400" x-text="headings.length + ' Topik'">{{ count($headings) }} Topik</span>
                        <span class="inline-flex h-8 w-8 items-center justify-center rounded-lg text-slate-500">
                            <svg aria-hidden="true" class="h-4 w-4 transition-transform duration-200 motion-reduce:transition-none" :class="open ? 'rotate-180' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6" /></svg>
                        </span>
                    </span>
                </div>
                <ol x-show="open" class="-mx-5 -mb-2.5 mt-3.5 space-y-1 text-sm text-slate-700 sm:-mx-6">
                    <template x-for="(item, idx) in headings" :key="item.id || idx">
                        <li>
                            <a
                                :href="'#' + item.id"
                                class="group flex w-full items-start gap-3 px-5 py-2.5 text-slate-700 transition-all duration-200 hover:-translate-y-0.5 hover:bg-slate-100 hover:text-[var(--jobseeker-primary)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--jobseeker-accent)] motion-reduce:transform-none motion-reduce:transition-none sm:px-6"
                            >
                                <span class="shrink-0 font-semibold text-slate-400 transition-colors group-hover:text-[var(--jobseeker-accent)]" x-text="(idx + 1) + '.'"></span>
                                <span class="flex-1 leading-relaxed underline-offset-4 group-hover:underline" x-text="item.text"></span>
                                <span class="shrink-0 text-slate-300 opacity-0 transition-opacity group-hover:opacity-100 group-hover:text-[var(--jobseeker-accent)]" aria-hidden="true">→</span>
                            </a>
                        </li>
                    </template>
                    @if ($hasHeadings)
                        @foreach ($headings as $index => $item)
                            <li x-show="false">
                                <a
                                    href="#{{ $item['id'] }}"
                                    class="group flex w-full items-start gap-3 px-5 py-2.5 text-slate-700 transition-all duration-200 hover:-translate-y-0.5 hover:bg-slate-100 hover:text-[var(--jobseeker-primary)] motion-reduce:transform-none motion-reduce:transition-none sm:px-6"
                                >
                                    <span class="shrink-0 font-semibold text-slate-400 group-hover:text-[var(--jobseeker-accent)]">{{ $index + 1 }}.</span>
                                    <span class="flex-1 leading-relaxed underline-offset-4 group-hover:underline">{{ $item['text'] }}</span>
                                </a>
                            </li>
                        @endforeach
                    @endif
                </ol>
                </nav>
            </div>

        </header>

        @if ($article->cover_url)<img data-article-reveal src="{{ $article->cover_url }}" alt="Sampul artikel {{ $article->title }}" width="1200" height="700" class="mt-6 aspect-[12/7] w-full rounded-xl object-cover">@endif

        @if ($article->rendered_body)
            <div data-article-content class="article-body mt-6">{{ $article->rendered_body }}</div>
        @else
            <div data-article-content class="article-body mt-6 break-words text-base leading-8 text-[var(--jobseeker-primary-dark)] sm:text-lg">{!! \App\ArticleDocument::renderParagraph($article->content) !!}</div>
        @endif

        @if (!empty($tags))
            <div class="mt-8 flex flex-wrap items-center gap-x-3 gap-y-1 text-base font-semibold text-[var(--jobseeker-primary)]" aria-label="Tag artikel">
                @foreach ($tags as $tag)
                    @if (!$loop->first)<span aria-hidden="true">•</span>@endif
                    <span>{{ $tag }}</span>
                @endforeach
            </div>
        @endif

        {{-- 3. Detail Artikel — FAQ Accordion --}}
        @if (!empty($faqs))
            <section class="mt-14 border-t border-slate-200 pt-10" aria-labelledby="article-faq-heading">
                <div class="mb-6">
                    <p class="text-xs font-bold uppercase tracking-[.18em] text-[var(--jobseeker-primary)]">Tanya Jawab</p>
                    <h2 id="article-faq-heading" class="mt-1 text-2xl font-bold tracking-tight text-slate-900">Pertanyaan Terkait Artikel</h2>
                    <p class="mt-2 text-sm text-slate-600">Informasi dan panduan seputar wawasan karier serta peluang kerja di StartWork.</p>
                </div>
                <x-accordion :items="$faqs" name="article-faq" />
            </section>
        @endif

        {{-- 4. Artikel Terbaru --}}
        @if (!empty($latestArticles) && $latestArticles->isNotEmpty())
            <section class="mt-14 rounded-xl border border-slate-200 bg-white p-5 sm:p-8" aria-labelledby="latest-articles-heading">
                <div class="mb-6 flex items-center gap-4">
                    <h2 id="latest-articles-heading" class="shrink-0 text-sm font-bold uppercase tracking-[.18em] text-slate-900">Artikel Terbaru</h2>
                    <span class="h-px flex-1 bg-slate-200" aria-hidden="true"></span>
                </div>
                <div class="grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                    @foreach ($latestArticles as $latest)
                        <a href="{{ route('articles.show', $latest->slug) }}" class="jobseeker-article-card group flex min-w-0 flex-col overflow-hidden rounded-xl border border-slate-200 bg-white focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--jobseeker-accent)]">
                            @if ($latest->cover_url)
                                <img src="{{ $latest->cover_url }}" alt="" loading="lazy" width="720" height="420" class="jobseeker-card-image aspect-video w-full object-cover">
                            @else
                                <div class="grid aspect-video w-full place-items-center bg-slate-100 text-slate-400">
                                    <svg class="h-8 w-8" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5"><rect x="3" y="3" width="18" height="18" rx="2" /><path d="m21 15-5-5L5 21" /></svg>
                                </div>
                            @endif
                            <div class="flex flex-1 flex-col p-4">
                                <h3 class="line-clamp-2 text-sm font-bold leading-snug text-slate-900 group-hover:text-[var(--jobseeker-primary)]">{{ $latest->title }}</h3>
                                <time class="mt-auto pt-3 text-xs font-semibold text-slate-500" datetime="{{ \Illuminate\Support\Carbon::parse($latest->published_at)->toDateString() }}">
                                    {{ \Illuminate\Support\Carbon::parse($latest->published_at)->translatedFormat('d F Y') }}
                                </time>
                            </div>
                        </a>
                    @endforeach
                </div>
                <div class="mt-6 flex justify-end">
                    <a href="{{ route('articles.index') }}" class="text-sm font-semibold text-[var(--jobseeker-primary)] underline-offset-4 hover:underline focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--jobseeker-accent)]">
                        Lihat semua <span aria-hidden="true">→</span>
                    </a>
                </div>
            </section>
        @endif

    </article>
    @vite('resources/js/article-motion.js')
@endsection
