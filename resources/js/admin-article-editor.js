const editor = document.querySelector('[data-article-editor]');
const adminArticleForm = document.querySelector('form[data-admin-form]');

// 1. FAQ Accordion Manager for Article Create and Edit
function initArticleFaqManager(form) {
    const container = form?.querySelector('[data-article-faq-container]');
    if (!container) return;

    const jsonInput = container.querySelector('#article-faq-json');
    const listElement = container.querySelector('[data-faq-list]');
    const emptyElement = container.querySelector('[data-faq-empty]');
    const addBtns = container.querySelectorAll('[data-add-faq], [data-add-faq-prompt]');

    let faqs = [];
    try {
        if (jsonInput?.value) {
            const parsed = JSON.parse(jsonInput.value);
            if (Array.isArray(parsed)) {
                faqs = parsed.map((f) => ({
                    question: typeof f?.question === 'string' ? f.question : '',
                    answer: typeof f?.answer === 'string' ? f.answer : '',
                    open: false,
                }));
            }
        }
    } catch {
        faqs = [];
    }

    const syncJson = () => {
        if (!jsonInput) return;
        const clean = faqs
            .map((f) => ({ question: (f.question || '').trim(), answer: (f.answer || '').trim() }))
            .filter((f) => f.question !== '' || f.answer !== '');
        jsonInput.value = clean.length > 0 ? JSON.stringify(clean) : '';
    };

    const render = () => {
        listElement.replaceChildren();
        if (faqs.length === 0) {
            emptyElement?.classList.remove('hidden');
            listElement.classList.add('hidden');
        } else {
            emptyElement?.classList.add('hidden');
            listElement.classList.remove('hidden');
        }

        faqs.forEach((faq, index) => {
            const details = document.createElement('details');
            details.className = 'jobseeker-faq rounded-xl border border-slate-200 bg-white p-4 transition-all shadow-xs';
            if (faq.open) details.open = true;

            const summary = document.createElement('summary');
            summary.className = 'flex cursor-pointer list-none items-center justify-between gap-3 font-semibold text-slate-900';

            const summaryLeft = document.createElement('div');
            summaryLeft.className = 'flex items-center gap-2.5 min-w-0';

            const badge = document.createElement('span');
            badge.className = 'grid h-6 w-6 shrink-0 place-items-center rounded-full bg-slate-200 text-xs font-bold text-slate-700';
            badge.textContent = String(index + 1);

            const title = document.createElement('span');
            title.className = 'truncate font-semibold text-sm text-slate-800';
            title.textContent = faq.question.trim() ? faq.question : `Pertanyaan ${index + 1} (belum diisi)`;

            summaryLeft.append(badge, title);

            const summaryRight = document.createElement('div');
            summaryRight.className = 'flex items-center gap-2 shrink-0';

            const deleteBtn = document.createElement('button');
            deleteBtn.type = 'button';
            deleteBtn.className = 'article-editor-icon-button article-editor-icon-button--danger h-8 w-8';
            deleteBtn.title = 'Hapus pertanyaan ini';
            deleteBtn.setAttribute('aria-label', `Hapus pertanyaan ${index + 1}`);
            deleteBtn.innerHTML = '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 7h16M10 11v7m4-7v7M6 7l1 14h10l1-14M9 7V4h6v3"/></svg>';
            deleteBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                if (window.confirm(`Hapus pertanyaan ${index + 1}?`)) {
                    faqs.splice(index, 1);
                    syncJson();
                    render();
                }
            });

            const indicator = document.createElement('span');
            indicator.className = 'jobseeker-faq-indicator text-xl font-normal leading-none text-slate-400';
            indicator.setAttribute('aria-hidden', 'true');
            indicator.textContent = '+';

            summaryRight.append(deleteBtn, indicator);
            summary.append(summaryLeft, summaryRight);

            const content = document.createElement('div');
            content.className = 'pt-4 space-y-3 border-t border-slate-100 mt-3';

            const qGroup = document.createElement('div');
            const qLabel = document.createElement('label');
            qLabel.className = 'admin-label text-xs';
            qLabel.textContent = 'Pertanyaan';
            const qInput = document.createElement('input');
            qInput.type = 'text';
            qInput.className = 'admin-input text-sm';
            qInput.value = faq.question;
            qInput.placeholder = 'Contoh: Apa persiapan dokumen utama?';
            qInput.maxLength = 255;
            qInput.addEventListener('input', () => {
                faq.question = qInput.value;
                title.textContent = faq.question.trim() ? faq.question : `Pertanyaan ${index + 1} (belum diisi)`;
                syncJson();
            });
            qGroup.append(qLabel, qInput);

            const aGroup = document.createElement('div');
            const aLabel = document.createElement('label');
            aLabel.className = 'admin-label text-xs';
            aLabel.textContent = 'Jawaban';
            const aTextarea = document.createElement('textarea');
            aTextarea.className = 'admin-input min-h-20 text-sm';
            aTextarea.value = faq.answer;
            aTextarea.placeholder = 'Tuliskan jawaban lengkap yang informatif...';
            aTextarea.maxLength = 2000;
            aTextarea.addEventListener('input', () => {
                faq.answer = aTextarea.value;
                syncJson();
            });
            aGroup.append(aLabel, aTextarea);

            content.append(qGroup, aGroup);
            details.append(summary, content);

            details.addEventListener('toggle', () => {
                faq.open = details.open;
            });

            listElement.append(details);
        });
    };

    addBtns.forEach((btn) => {
        btn.addEventListener('click', () => {
            faqs.push({ question: '', answer: '', open: true });
            syncJson();
            render();
            const lastDetails = listElement.lastElementChild;
            const input = lastDetails?.querySelector('input');
            input?.focus();
        });
    });

    form.addEventListener('submit', () => {
        syncJson();
    });

    render();
}

if (adminArticleForm) {
    initArticleFaqManager(adminArticleForm);
}

// 1b. Tags Chip Input for Article Create and Edit
function initArticleTagsManager(form) {
    const container = form?.querySelector('[data-article-tags]');
    if (!container) return;

    const jsonInput = container.querySelector('[data-tags-json]');
    const chipsElement = container.querySelector('[data-tags-chips]');
    const draftInput = container.querySelector('[data-tags-draft]');

    let tags = [];
    try {
        const parsed = JSON.parse(jsonInput?.value || '[]');
        if (Array.isArray(parsed)) tags = parsed.filter((tag) => typeof tag === 'string');
    } catch {
        tags = [];
    }

    const syncJson = () => {
        if (jsonInput) jsonInput.value = tags.length > 0 ? JSON.stringify(tags) : '';
    };

    const render = () => {
        chipsElement.querySelectorAll('[data-tag-chip]').forEach((chip) => chip.remove());
        tags.forEach((tag, index) => {
            const chip = document.createElement('span');
            chip.dataset.tagChip = '';
            chip.className = 'inline-flex items-center gap-1 rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700';

            const label = document.createElement('span');
            label.textContent = tag;

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'text-slate-400 hover:text-rose-600';
            removeBtn.setAttribute('aria-label', `Hapus tag ${tag}`);
            removeBtn.textContent = '✕';
            removeBtn.addEventListener('click', () => {
                tags.splice(index, 1);
                syncJson();
                render();
            });

            chip.append(label, removeBtn);
            chipsElement.insertBefore(chip, draftInput);
        });
    };

    draftInput?.addEventListener('keydown', (event) => {
        if (event.key !== 'Enter') return;
        event.preventDefault();
        const value = draftInput.value.trim();
        draftInput.value = '';
        if (value === '' || tags.length >= 15 || tags.includes(value)) return;
        tags.push(value);
        syncJson();
        render();
    });

    form.addEventListener('submit', () => syncJson());

    syncJson();
    render();
}

if (adminArticleForm) {
    initArticleTagsManager(adminArticleForm);
}

// 2. Article Block Editor & Hyperlink Tool
if (editor) {
    const form = editor.closest('form');
    const contentInput = form.querySelector('[name="content"]');
    const documentInput = editor.querySelector('[name="body_json"]');
    const blocksElement = editor.querySelector('[data-editor-blocks]');
    const status = editor.querySelector('[data-editor-status]');
    const fileInput = editor.querySelector('[data-editor-image-file]');
    // When creating a new article, images are staged under a client-generated id; the server
    // reuses it as the article's real id on save, so the already-uploaded files stay linked.
    const newIdInput = form.querySelector('[data-editor-new-id]');
    if (newIdInput && !newIdInput.value) newIdInput.value = crypto.randomUUID();
    const articleId = editor.dataset.articleId || newIdInput?.value;

    // Hyperlink Dialog Elements
    const linkDialog = editor.querySelector('[data-link-dialog]');
    const linkDialogTitle = linkDialog?.querySelector('[data-link-dialog-title]');
    const linkTextInput = linkDialog?.querySelector('[data-link-text]');
    const linkUrlInput = linkDialog?.querySelector('[data-link-url]');
    const linkSaveBtn = linkDialog?.querySelector('[data-link-save]');
    const linkDeleteBtn = linkDialog?.querySelector('[data-link-delete]');
    const linkCancelBtns = linkDialog?.querySelectorAll('[data-link-cancel]');

    let linkTargetField = null;
    let linkTargetBlock = null;
    let linkTargetRange = null;
    let linkTargetAnchor = null;

    let activeIndex = -1;
    let blocks;

    try {
        blocks = JSON.parse(documentInput.value).blocks;
        if (!Array.isArray(blocks)) throw new Error();
    } catch {
        blocks = contentInput.value.trim()
            ? contentInput.value.split(/\n\s*\n/).map((value) => ({ type: 'paragraph', text: value }))
            : [{ type: 'paragraph', text: '' }];
    }

    const element = (tag, className, label) => {
        const node = document.createElement(tag);
        node.className = className;
        if (label !== undefined) node.textContent = label;
        return node;
    };

    // Rich text fields show real bold/italic/underline/links/lists; the stored block.text stays
    // the same lightweight markup (**bold**, *italic*, __underline__, [label](url), "- "/"1. " lines)
    // ArticleDocument renders, so no backend change is needed to support any of this.
    const escapeHtml = (text) => text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;');

    const inlineMarkdownToHtml = (text) => escapeHtml(text)
        .replace(/\*\*(.+?)\*\*/gs, '<strong>$1</strong>')
        .replace(/\*([^*\n]+)\*/g, '<em>$1</em>')
        .replace(/__(.+?)__/gs, '<u>$1</u>')
        .replace(/\[([^\]]+)\]\(((?:https?:\/\/|\/|mailto:)(?:[^\s()]+|\([^\s()]*\))+)\)/g, '<a href="$2">$1</a>');

    // A line starting with "- "/"* "/"• " or "1. "/"1) " (e.g. pasted from another document)
    // becomes part of an indented <ul>/<ol>; everything else stays one <div> per line. Each line
    // is its own block (not <br>-joined text) so the browser's native list commands, which only
    // operate on block boundaries, have something to convert when Bullet/Nomor List is clicked.
    const markdownToEditorHtml = (text) => {
        const lines = (text || '').split(/\r\n|\r|\n/);
        let html = '';
        let mode = null; // null|'p'|'ul'|'ol'
        let buffer = [];
        const flush = () => {
            if (buffer.length === 0) return;
            html += mode === 'p'
                ? buffer.map((line) => `<div>${inlineMarkdownToHtml(line) || '<br>'}</div>`).join('')
                : `<${mode}>${buffer.map((item) => `<li>${inlineMarkdownToHtml(item)}</li>`).join('')}</${mode}>`;
            buffer = [];
        };
        lines.forEach((line) => {
            const trimmed = line.trim();
            const bullet = trimmed.match(/^[-*•]\s+(.+)$/);
            const numbered = trimmed.match(/^\d+[.)]\s+(.+)$/);
            if (bullet) {
                if (mode !== 'ul') { flush(); mode = 'ul'; }
                buffer.push(bullet[1]);
            } else if (numbered) {
                if (mode !== 'ol') { flush(); mode = 'ol'; }
                buffer.push(numbered[1]);
            } else {
                if (mode !== 'p') { flush(); mode = 'p'; }
                buffer.push(line);
            }
        });
        flush();

        return html;
    };

    // Tags whose text must never leak into the output when walking pasted clipboard HTML
    // (e.g. Word/Google Docs wrap pasted content in a <style> block of raw CSS source).
    const ignoredTags = new Set(['script', 'style', 'head', 'meta', 'link', 'title']);

    const editorHtmlToMarkdown = (root) => {
        const walk = (node) => {
            let out = '';
            node.childNodes.forEach((child) => {
                if (child.nodeType === Node.TEXT_NODE) {
                    out += child.textContent;
                    return;
                }
                if (child.nodeType !== Node.ELEMENT_NODE) return;
                const tag = child.tagName.toLowerCase();
                if (ignoredTags.has(tag)) return;
                if (tag === 'ul' || tag === 'ol') {
                    const items = [...child.children].filter((c) => c.tagName === 'LI')
                        .map((li, i) => (tag === 'ol' ? `${i + 1}. ` : '- ') + walk(li).trim());
                    out += (out !== '' ? '\n' : '') + items.join('\n');
                    return;
                }
                const inner = walk(child);
                if (tag === 'br') out += '\n';
                else if (tag === 'div' || tag === 'p') {
                    // A lone <br> inside a div/p is just how browsers mark an empty line; the
                    // div boundary itself already accounts for that line break below.
                    const isBlankLine = child.childNodes.length === 1 && child.firstChild.nodeType === Node.ELEMENT_NODE
                        && child.firstChild.tagName === 'BR';
                    out += (out !== '' ? '\n' : '') + (isBlankLine ? '' : inner);
                }
                else if ((tag === 'strong' || tag === 'b') && inner.trim() !== '') out += `**${inner}**`;
                else if ((tag === 'em' || tag === 'i') && inner.trim() !== '') out += `*${inner}*`;
                else if (tag === 'u' && inner.trim() !== '') out += `__${inner}__`;
                else if (tag === 'a') out += `[${inner}](${child.getAttribute('href') || ''})`;
                else out += inner;
            });
            return out;
        };

        return walk(root);
    };

    // Enter always starts a new <div> (Firefox otherwise defaults to <br>): the Bullet/Nomor List
    // commands below only know how to convert block elements, not a flat run of <br>-joined text.
    document.execCommand('defaultParagraphSeparator', false, 'div');

    const iconPaths = {
        up: 'M12 19V5m-6 6 6-6 6 6',
        down: 'M12 5v14m-6-6 6 6 6-6',
        trash: 'M4 7h16M10 11v7m4-7v7M6 7l1 14h10l1-14M9 7V4h6v3',
        paragraph: 'M4 6h16M4 10h16M4 14h10M4 18h10',
        heading: 'M4 6v12M12 6v12M4 12h8M17 8h4M19 8v10',
        table: 'M3 4h18v16H3zM3 10h18M3 15h18M9 4v16M15 4v16',
        image: 'M3 4h18v16H3zM6 17l5-5 3 3 3-3 4 4M8 8h.01',
        link: 'M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71',
        bold: 'M6 4h8a4 4 0 0 1 4 4 4 4 0 0 1-4 4H6zM6 12h9a4 4 0 0 1 4 4 4 4 0 0 1-4 4H6z',
        italic: 'M19 4h-9M14 20H5M15 4 9 20',
        underline: 'M6 3v7a6 6 0 0 0 12 0V3M4 21h16',
        'bullet-list': 'M8 6h13M8 12h13M8 18h13M3 6h.01M3 12h.01M3 18h.01',
        'number-list': 'M10 6h11M10 12h11M10 18h11M4 6h1v4M4 10h2M6 18H4c0-1 2-2 2-3s-1-1.5-2-1',
    };

    const icon = (name) => {
        const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
        svg.setAttribute('viewBox', '0 0 24 24');
        svg.setAttribute('fill', 'none');
        svg.setAttribute('stroke', 'currentColor');
        svg.setAttribute('stroke-width', '1.8');
        svg.setAttribute('stroke-linecap', 'round');
        svg.setAttribute('stroke-linejoin', 'round');
        svg.setAttribute('aria-hidden', 'true');
        svg.setAttribute('focusable', 'false');
        const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
        path.setAttribute('d', iconPaths[name] || iconPaths.paragraph);
        svg.append(path);
        return svg;
    };

    const button = (label, action, disabled = false, iconName = null, preserveSelection = false) => {
        const control = element('button', iconName ? 'article-editor-icon-button' : 'admin-button-quiet', iconName ? undefined : label);
        control.type = 'button';
        control.disabled = disabled;
        if (iconName) {
            control.append(icon(iconName));
            control.setAttribute('aria-label', label);
            control.title = label;
            if (iconName === 'trash') control.classList.add('article-editor-icon-button--danger');
        }
        // Keeps the rich text field's selection intact so Bold/Italic/Underline/Link apply to it, not an empty caret.
        if (preserveSelection) control.addEventListener('mousedown', (event) => event.preventDefault());
        control.addEventListener('click', action);
        return control;
    };

    const input = (value, label, onChange) => {
        const control = element('input', 'article-editor-cell');
        control.type = 'text';
        control.value = value;
        control.setAttribute('aria-label', label);
        control.addEventListener('input', () => onChange(control.value));
        return control;
    };

    const normalizeUrl = (url) => {
        const trimmed = url.trim();
        if (!trimmed.startsWith('http://') && !trimmed.startsWith('https://') && !trimmed.startsWith('/') && !trimmed.startsWith('mailto:')) {
            return 'https://' + trimmed;
        }
        return trimmed;
    };

    const findAnchorAncestor = (node, field) => {
        let el = node?.nodeType === Node.TEXT_NODE ? node.parentNode : node;
        while (el && el !== field) {
            if (el.tagName === 'A') return el;
            el = el.parentNode;
        }
        return null;
    };

    const applyLink = (label, url) => {
        if (linkTargetAnchor) {
            linkTargetAnchor.textContent = label;
            linkTargetAnchor.setAttribute('href', url);
        } else {
            const a = document.createElement('a');
            a.href = url;
            a.textContent = label;
            if (linkTargetRange) {
                linkTargetRange.deleteContents();
                linkTargetRange.insertNode(a);
            } else {
                linkTargetField?.append(a);
            }
        }
        if (linkTargetField && linkTargetBlock) linkTargetBlock.text = editorHtmlToMarkdown(linkTargetField);
    };

    const handleHyperlink = (field, block) => {
        linkTargetField = field;
        linkTargetBlock = block;
        const selection = window.getSelection();
        const range = selection?.rangeCount && field.contains(selection.getRangeAt(0).commonAncestorContainer)
            ? selection.getRangeAt(0) : null;
        linkTargetRange = range ? range.cloneRange() : null;
        linkTargetAnchor = range ? findAnchorAncestor(range.commonAncestorContainer, field) : null;
        const selectedText = range ? range.toString().trim() : '';

        if (linkTargetAnchor) {
            if (linkDialogTitle) linkDialogTitle.textContent = 'Edit Hyperlink';
            if (linkTextInput) linkTextInput.value = linkTargetAnchor.textContent;
            if (linkUrlInput) linkUrlInput.value = linkTargetAnchor.getAttribute('href') || '';
            linkDeleteBtn?.classList.remove('hidden');
            if (linkDialog) linkDialog.dataset.mode = 'edit';
        } else {
            if (linkDialogTitle) linkDialogTitle.textContent = 'Tambah Hyperlink';
            if (linkTextInput) linkTextInput.value = selectedText;
            if (linkUrlInput) linkUrlInput.value = '';
            linkDeleteBtn?.classList.add('hidden');
            if (linkDialog) linkDialog.dataset.mode = 'add';
        }

        if (linkDialog && typeof linkDialog.showModal === 'function') {
            linkDialog.showModal();
            if (linkTextInput?.value) {
                linkUrlInput?.focus();
            } else {
                linkTextInput?.focus();
            }
        } else {
            const defaultText = selectedText || (linkTargetAnchor ? linkTargetAnchor.textContent : '');
            const label = window.prompt('Teks Tautan:', defaultText);
            if (!label) return;
            const url = window.prompt('URL Tautan:', linkTargetAnchor ? linkTargetAnchor.getAttribute('href') : 'https://');
            if (url) applyLink(label.trim(), normalizeUrl(url));
        }
    };

    linkSaveBtn?.addEventListener('click', () => {
        const label = linkTextInput?.value.trim() || '';
        const url = linkUrlInput?.value.trim() || '';
        if (!label) {
            linkTextInput?.focus();
            return;
        }
        if (!url) {
            linkUrlInput?.focus();
            return;
        }
        applyLink(label, normalizeUrl(url));
        linkDialog?.close();
        linkTargetField?.focus();
    });

    linkDeleteBtn?.addEventListener('click', () => {
        if (linkTargetAnchor) {
            linkTargetAnchor.replaceWith(document.createTextNode(linkTargetAnchor.textContent));
            if (linkTargetField && linkTargetBlock) linkTargetBlock.text = editorHtmlToMarkdown(linkTargetField);
        }
        linkDialog?.close();
        linkTargetField?.focus();
    });

    linkCancelBtns?.forEach((btn) => {
        btn.addEventListener('click', () => {
            linkDialog?.close();
            linkTargetField?.focus();
        });
    });

    // document.execCommand is deprecated but still the simplest way to toggle bold/italic/underline
    // on the current selection inside a contenteditable field across current browsers.
    const applyFormat = (field, block, command) => {
        field.focus();
        document.execCommand(command);
        block.text = editorHtmlToMarkdown(field);
    };

    // execCommand('insertUnorderedList'/'insertOrderedList') is unreliable across browsers once the
    // field mixes plain <div> lines with other markup, so bullet/numbered lists are toggled by hand:
    // every top-level <div>/<li> line the selection touches becomes one <ul>/<ol>, or back again.
    const toggleList = (field, block, style) => {
        field.focus();
        const selection = window.getSelection();
        const range = selection?.rangeCount && field.contains(selection.getRangeAt(0).commonAncestorContainer)
            ? selection.getRangeAt(0) : null;
        const topLevel = [...field.childNodes];
        const touched = (range ? topLevel.filter((node) => range.intersectsNode(node)) : topLevel.slice(0, 1))
            .filter((node) => node.nodeType === Node.ELEMENT_NODE || node.nodeType === Node.TEXT_NODE);
        if (touched.length === 0) return;

        const tag = style === 'number' ? 'OL' : 'UL';
        const alreadyList = touched.every((node) => node.nodeType === Node.ELEMENT_NODE && node.tagName === tag);

        if (alreadyList) {
            touched.forEach((node) => {
                [...node.children].forEach((li) => {
                    const div = document.createElement('div');
                    div.append(...li.childNodes);
                    node.before(div);
                });
                node.remove();
            });
        } else {
            const list = document.createElement(tag.toLowerCase());
            touched.forEach((node) => {
                if (node.nodeType === Node.ELEMENT_NODE && (node.tagName === 'UL' || node.tagName === 'OL')) {
                    list.append(...node.children);
                } else {
                    const li = document.createElement('li');
                    li.append(...(node.nodeType === Node.ELEMENT_NODE ? node.childNodes : [node.cloneNode(true)]));
                    list.append(li);
                }
            });
            touched[0].before(list);
            touched.forEach((node) => node.remove());
        }

        block.text = editorHtmlToMarkdown(field);
    };

    const refresh = (focusIndex = null) => {
        blocksElement.replaceChildren();
        blocks.forEach((block, index) => {
            const section = element('section', 'article-editor-block');
            section.addEventListener('focusin', () => { activeIndex = index; });
            const header = element('div', 'article-editor-block-header');
            const names = {
                paragraph: 'Paragraf',
                heading: 'Heading ' + block.level,
                table: 'Tabel perbandingan',
                image: 'Gambar dalam isi',
            };
            header.append(element('strong', 'text-sm text-slate-800', (index + 1) + '. ' + (names[block.type] || 'Blok')));
            const actions = element('div', 'article-editor-actions');

            let field = null;
            if (block.type === 'paragraph' || block.type === 'heading') {
                field = element('div', 'admin-input article-editor-richtext');
                field.contentEditable = 'true';
                field.setAttribute('role', 'textbox');
                field.setAttribute('aria-multiline', 'true');
                field.dataset.richField = '';
                field.style.minHeight = block.type === 'paragraph' ? '6rem' : '3rem';
                field.innerHTML = markdownToEditorHtml(block.text);
                field.setAttribute('aria-label', names[block.type] + ' ' + (index + 1));
                field.addEventListener('input', () => { block.text = editorHtmlToMarkdown(field); });
                if (block.type === 'paragraph') {
                    // Pasted text (e.g. from another document) keeps its bullet/numbered lines
                    // indented instead of landing as flat text; other formatting stays intact too.
                    field.addEventListener('paste', (event) => {
                        const html = event.clipboardData?.getData('text/html');
                        let markdown;
                        if (html) {
                            // Rich sources (Word, Google Docs, another article) carry real <ul>/<li>
                            // markup here, not in text/plain. Parsing is inert (no scripts run) and
                            // only text/known tags ever come back out via editorHtmlToMarkdown.
                            markdown = editorHtmlToMarkdown(new DOMParser().parseFromString(html, 'text/html').body);
                        } else {
                            markdown = event.clipboardData?.getData('text/plain') || '';
                        }
                        event.preventDefault();
                        document.execCommand('insertHTML', false, markdownToEditorHtml(markdown));
                        block.text = editorHtmlToMarkdown(field);
                    });
                }

                actions.append(
                    button('Tebal pada blok ' + (index + 1), () => applyFormat(field, block, 'bold'), false, 'bold', true),
                    button('Miring pada blok ' + (index + 1), () => applyFormat(field, block, 'italic'), false, 'italic', true),
                    button('Garis bawah pada blok ' + (index + 1), () => applyFormat(field, block, 'underline'), false, 'underline', true),
                );
                if (block.type === 'paragraph') {
                    actions.append(
                        button('Bullet list pada blok ' + (index + 1), () => toggleList(field, block, 'bullet'), false, 'bullet-list', true),
                        button('Nomor list pada blok ' + (index + 1), () => toggleList(field, block, 'number'), false, 'number-list', true),
                    );
                }
                actions.append(
                    button('Hyperlink teks pada blok ' + (index + 1), () => handleHyperlink(field, block), false, 'link', true),
                );
            }

            actions.append(
                button('Pindahkan blok ' + (index + 1) + ' ke atas', () => move(index, -1), index === 0, 'up'),
                button('Pindahkan blok ' + (index + 1) + ' ke bawah', () => move(index, 1), index === blocks.length - 1, 'down'),
                button('Hapus blok ' + (index + 1), () => {
                    if (!window.confirm('Hapus blok ini dari artikel?')) return;
                    blocks.splice(index, 1);
                    activeIndex = -1;
                    refresh();
                }, false, 'trash'),
            );
            header.append(actions);
            section.append(header);

            if (block.type === 'paragraph' || block.type === 'heading') {
                section.append(field);
            } else if (block.type === 'table') {
                const scroll = element('div', 'article-editor-table-scroll');
                const table = element('table', 'article-editor-table');
                const head = document.createElement('thead');
                const headRow = document.createElement('tr');
                block.headers.forEach((value, column) => {
                    const cell = document.createElement('th');
                    cell.append(input(value, 'Judul kolom ' + (column + 1), (text) => { block.headers[column] = text; }));
                    headRow.append(cell);
                });
                head.append(headRow);
                const body = document.createElement('tbody');
                block.rows.forEach((row, rowIndex) => {
                    const tr = document.createElement('tr');
                    row.forEach((value, column) => {
                        const cell = document.createElement('td');
                        cell.append(input(value, 'Baris ' + (rowIndex + 1) + ', kolom ' + (column + 1), (text) => { row[column] = text; }));
                        tr.append(cell);
                    });
                    body.append(tr);
                });
                table.append(head, body);
                scroll.append(table);
                section.append(scroll);
                const tableActions = element('div', 'article-editor-actions');
                tableActions.append(
                    button('Tambah baris', () => { block.rows.push(block.headers.map(() => '')); refresh(); }, block.rows.length >= 40),
                    button('Hapus baris terakhir', () => { block.rows.pop(); refresh(); }, block.rows.length < 2),
                    button('Tambah kolom', () => { block.headers.push(''); block.rows.forEach((row) => row.push('')); refresh(); }, block.headers.length >= 8),
                    button('Hapus kolom terakhir', () => { block.headers.pop(); block.rows.forEach((row) => row.pop()); refresh(); }, block.headers.length <= 2),
                );
                section.append(tableActions);
            } else if (block.type === 'image') {
                const preview = element('img', 'article-editor-image');
                preview.src = '/api/admin/articles/' + articleId + '/images/' + encodeURIComponent(block.file);
                preview.alt = block.alt || 'Pratinjau gambar artikel';
                section.append(preview);
                const altLabel = element('label', 'admin-label', 'Teks alternatif gambar');
                const alt = input(block.alt || '', 'Teks alternatif gambar ' + (index + 1), (text) => { block.alt = text; });
                alt.maxLength = 255;
                alt.required = true;
                altLabel.append(alt);
                const captionLabel = element('label', 'admin-label', 'Keterangan gambar (opsional)');
                const caption = input(block.caption || '', 'Keterangan gambar ' + (index + 1), (text) => { block.caption = text; });
                caption.maxLength = 500;
                captionLabel.append(caption);
                section.append(altLabel, captionLabel);
            }
            blocksElement.append(section);
        });
        if (focusIndex !== null) {
            const field = blocksElement.children[focusIndex]?.querySelector('[data-rich-field], input')
                || blocksElement.children[focusIndex]?.querySelector('button');
            field?.focus();
            blocksElement.children[focusIndex]?.scrollIntoView({ block: 'center' });
        }
    };

    const move = (index, direction) => {
        const next = index + direction;
        [blocks[index], blocks[next]] = [blocks[next], blocks[index]];
        activeIndex = next;
        refresh(next);
    };

    const add = (block) => {
        const position = activeIndex < 0 ? blocks.length : activeIndex + 1;
        blocks.splice(position, 0, block);
        activeIndex = position;
        refresh(position);
    };

    editor.querySelectorAll('[data-add-block]').forEach((control) => {
        const type = control.dataset.addBlock;
        control.prepend(icon(type.startsWith('heading') ? 'heading' : type));
        control.addEventListener('click', () => {
            if (type === 'image') {
                fileInput?.click();
            } else if (type === 'table') {
                add({ type: 'table', headers: ['Aspek', 'Pilihan A', 'Pilihan B'], rows: [['', '', ''], ['', '', '']] });
            } else if (type.startsWith('heading')) {
                add({ type: 'heading', level: Number(type.slice(-1)), text: '' });
            } else {
                add({ type: 'paragraph', text: '' });
            }
        });
    });

    // Plain click on a link opens it (Ctrl/Cmd+click too); a drag-selection is
    // left alone so links stay editable via the toolbar dialog.
    blocksElement.addEventListener('click', (e) => {
        const anchor = e.target.closest('a[href]');
        if (!anchor || !blocksElement.contains(anchor)) return;
        if (!window.getSelection()?.isCollapsed) return;
        e.preventDefault();
        window.open(anchor.href, '_blank', 'noopener,noreferrer');
    });

    const formatLinkBtn = editor.querySelector('[data-format="link"]');
    if (formatLinkBtn) {
        formatLinkBtn.prepend(icon('link'));
        formatLinkBtn.addEventListener('click', () => {
            const targetSection = activeIndex >= 0 ? blocksElement.children[activeIndex] : null;
            const field = targetSection?.querySelector('[data-rich-field]');
            const block = activeIndex >= 0 ? blocks[activeIndex] : null;
            if (field && block && (block.type === 'paragraph' || block.type === 'heading')) {
                handleHyperlink(field, block);
            } else {
                const firstTextField = blocksElement.querySelector('[data-rich-field]');
                const firstBlock = blocks.find((b) => b.type === 'paragraph' || b.type === 'heading');
                if (firstTextField && firstBlock) {
                    handleHyperlink(firstTextField, firstBlock);
                } else {
                    add({ type: 'paragraph', text: '' });
                    const newField = blocksElement.children[activeIndex]?.querySelector('[data-rich-field]');
                    if (newField) handleHyperlink(newField, blocks[activeIndex]);
                }
            }
        });
    }

    fileInput?.addEventListener('change', async () => {
        const file = fileInput.files?.[0];
        if (!file) return;
        if (!['image/jpeg', 'image/png', 'image/webp'].includes(file.type) || file.size > 8 * 1024 * 1024) {
            status.textContent = 'Pilih gambar JPG, PNG, atau WebP dengan ukuran maksimal 8 MB.';
            fileInput.value = '';
            return;
        }
        status.textContent = 'Mengunggah gambar…';
        const data = new FormData();
        data.append('image', file);
        try {
            const response = await fetch('/api/admin/articles/' + articleId + '/images', {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
                },
                credentials: 'same-origin',
                body: data,
            });
            const result = await response.json().catch(() => ({}));
            if (!response.ok) throw new Error(result.errors?.image?.[0] || result.message || 'Unggah gagal.');
            add({ type: 'image', file: result.file, alt: '', caption: '' });
            status.textContent = 'Gambar ditambahkan. Isi teks alternatif sebelum menyimpan.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            fileInput.value = '';
        }
    });

    form.addEventListener('submit', (event) => {
        documentInput.value = JSON.stringify({ blocks });
        contentInput.value = blocks.flatMap((block) => {
            if (block.text !== undefined) return block.text;
            if (block.type === 'table') return [...block.headers, ...block.rows.flat()].join(' ');
            return block.caption || '';
        }).join('\n').trim();
        if (form.querySelector('[name="status"]:checked')?.value === 'published' && !contentInput.value) {
            event.preventDefault();
            event.stopPropagation();
            status.textContent = 'Isi artikel wajib diisi sebelum diterbitkan.';
            editor.focus();
        }
    });

    contentInput.classList.add('hidden');
    contentInput.required = false;
    form.querySelector('[data-editor-fallback-help]')?.classList.add('hidden');
    editor.classList.remove('hidden');
    refresh();
}
