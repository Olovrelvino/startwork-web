import './admin-article-editor.js';

// Toast fixed at the bottom-right corner for every success/error message, success or
// failure alike, instead of a banner at the top of the page.
const feedback = document.querySelector('#admin-feedback');
let feedbackTimer;

function showFeedback(message, type = 'error') {
    if (!feedback) return;
    clearTimeout(feedbackTimer);

    const success = type === 'success';
    feedback.className = `fixed bottom-4 right-4 z-[70] flex max-w-sm items-center gap-3 rounded-lg border bg-white px-4 py-3 text-sm shadow-lg sm:bottom-6 sm:right-6 ${success ? 'border-emerald-300 text-emerald-900' : 'border-rose-300 text-rose-900'}`;
    feedback.querySelector('[data-toast-icon]').className = `grid h-6 w-6 shrink-0 place-items-center rounded-full font-bold ${success ? 'bg-emerald-100' : 'bg-rose-100'}`;
    feedback.querySelector('[data-toast-icon]').textContent = success ? '✓' : '!';
    feedback.querySelector('[data-toast-message]').textContent = message;
    feedback.setAttribute('role', success ? 'status' : 'alert');
    feedback.setAttribute('aria-live', success ? 'polite' : 'assertive');
    feedbackTimer = setTimeout(() => feedback.classList.add('hidden'), success ? 5000 : 8000);
}

// Server error messages can carry the full raw SQL query (e.g. "... (SQL: insert into ...)")
// or a stack trace when APP_DEBUG is on; keep only the relevant lead-in so the toast stays short.
function shortErrorMessage(message, status) {
    if (!message) return `Permintaan gagal (${status}). Periksa data dan coba lagi.`;
    const trimmed = message.split(/\s*\((?:Connection|SQL):/)[0].trim();
    return trimmed.length > 160 ? trimmed.slice(0, 157) + '...' : trimmed;
}

function offerLoginLink() {
    if (!feedback) return;
    const link = document.createElement('a');
    link.href = '/login';
    link.target = '_blank';
    link.rel = 'noopener noreferrer';
    link.className = 'ml-2 shrink-0 font-semibold underline underline-offset-2';
    link.textContent = 'Buka login';
    feedback.append(link);
}

const lastMessage = sessionStorage.getItem('admin-success-message');
if (lastMessage) {
    sessionStorage.removeItem('admin-success-message');
    showFeedback(lastMessage, 'success');
}

const flashSuccess = document.querySelector('meta[name="admin-flash-success"]')?.content;
if (flashSuccess) showFeedback(flashSuccess, 'success');

function clearFieldErrors(form) {
    form.querySelectorAll('[data-admin-field-error]').forEach((node) => node.remove());
    form.querySelectorAll('[aria-invalid="true"]').forEach((field) => {
        field.removeAttribute('aria-invalid');
        field.removeAttribute('aria-describedby');
    });
}

document.addEventListener('change', (event) => {
    const input = event.target;
    if (!(input instanceof HTMLInputElement) || !input.matches('[data-admin-image-input]')) return;

    const preview = input.parentElement.querySelector('[data-admin-preview]');
    if (!(preview instanceof HTMLImageElement)) return;
    if (preview.dataset.objectUrl) URL.revokeObjectURL(preview.dataset.objectUrl);

    const file = input.files?.[0];
    if (!file) {
        preview.classList.add('hidden');
        return;
    }
    const mimeByExtension = { '.jpg': 'image/jpeg', '.jpeg': 'image/jpeg', '.png': 'image/png', '.webp': 'image/webp' };
    const extensions = (input.accept || '.jpg,.jpeg,.png').split(',').map((ext) => ext.trim().toLowerCase());
    const acceptedMimes = extensions.map((ext) => mimeByExtension[ext]).filter(Boolean);
    const maxBytes = Number(input.dataset.maxBytes) || 2 * 1024 * 1024;
    if (!acceptedMimes.includes(file.type) || file.size > maxBytes) {
        input.value = '';
        preview.classList.add('hidden');
        const names = [...new Set(extensions.map((ext) => ext.replace('.', '').toUpperCase()))].join(', ');
        showFeedback(`Pilih gambar ${names} dengan ukuran maksimal ${Math.round(maxBytes / (1024 * 1024))} MB.`);
        return;
    }

    preview.dataset.objectUrl = URL.createObjectURL(file);
    preview.src = preview.dataset.objectUrl;
    preview.classList.remove('hidden');
});

function showFieldErrors(form, errors) {
    let firstField = null;

    for (const [name, messages] of Object.entries(errors)) {
        const field = form.elements.namedItem(name);
        if (!(field instanceof HTMLElement)) continue;

        const error = document.createElement('p');
        error.dataset.adminFieldError = '';
        error.className = 'mt-1 text-sm text-rose-700';
        error.textContent = messages.join(' ');
        error.id = `${field.id || name}-error`;
        const target = name === 'body_json' ? form.querySelector('[data-article-editor]') : field;
        (target || field).setAttribute('aria-invalid', 'true');
        (target || field).setAttribute('aria-describedby', error.id);
        if (name === 'body_json' && target) {
            target.prepend(error);
        } else {
            (target || field).insertAdjacentElement('afterend', error);
        }
        firstField ??= target || field;
    }

    firstField?.focus();
}

document.addEventListener('submit', async (event) => {
    const form = event.target;
    if (!(form instanceof HTMLFormElement) || !form.matches('[data-admin-form]')) return;

    event.preventDefault();
    clearFieldErrors(form);

    const submitButton = form.querySelector('[type="submit"]');
    const originalLabel = submitButton?.textContent;
    if (submitButton) {
        submitButton.disabled = true;
        submitButton.textContent = form.dataset.method === 'DELETE' ? 'Menghapus…' : 'Menyimpan…';
    }

    const method = form.dataset.method || 'POST';
    const formData = new FormData(form);
    const expiresAt = form.querySelector('input[name="expires_at"][type="datetime-local"]');
    if (expiresAt?.value) formData.set('expires_at', expiresAt.value + '+07:00');
    const isMultipart = form.enctype === 'multipart/form-data';
    const headers = {
        'Accept': 'application/json',
        'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '',
    };

    if (method === 'DELETE') formData.delete('_token');
    if (isMultipart && method === 'PUT') formData.set('_method', 'PUT');
    let body;
    if (method !== 'DELETE') {
        body = isMultipart ? formData : new URLSearchParams(formData);
        if (!isMultipart) headers['Content-Type'] = 'application/x-www-form-urlencoded;charset=UTF-8';
    }

    try {
        const response = await fetch(form.action, {
            method: isMultipart && method === 'PUT' ? 'POST' : method,
            headers,
            credentials: 'same-origin',
            body,
        });
        const result = response.status === 204 ? {} : await response.json().catch(() => ({}));

        if (!response.ok) {
            if (response.status === 422 && result.errors) {
                showFieldErrors(form, result.errors);
                showFeedback('Periksa kembali kolom yang ditandai. Data belum disimpan.');
            } else if (response.status === 419) {
                showFeedback('Sesi berakhir. Buka halaman login di tab baru, lalu kembali ke formulir ini dan coba lagi.');
                offerLoginLink();
            } else if (response.status === 401) {
                showFeedback('Sesi login tidak aktif. Masuk kembali sebelum melanjutkan.');
                offerLoginLink();
            } else {
                showFeedback(shortErrorMessage(result.message, response.status));
            }
            return;
        }

        const destination = form.dataset.successUrl?.replace('{id}', result.data?.id || '');
        const message = form.dataset.successMessage || result.message || 'Perubahan berhasil disimpan.';
        if (destination) {
            sessionStorage.setItem('admin-success-message', message);
            window.location.assign(destination);
        } else {
            showFeedback(message, 'success');
        }
    } catch {
        showFeedback('Koneksi terputus. Perubahan belum dapat dipastikan; muat ulang data sebelum mencoba lagi.');
    } finally {
        if (submitButton) {
            submitButton.disabled = false;
            submitButton.textContent = originalLabel;
        }
    }
});
