import { animate, inView } from 'motion';

// Scroll-reveal untuk judul, paragraf, heading dan gambar pada halaman detail artikel.
if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const ease = [0.22, 1, 0.36, 1];
    const targets = document.querySelectorAll('[data-article-reveal], [data-article-content] > *');

    targets.forEach((el) => {
        animate(el, { opacity: 0, y: 24 }, { duration: 0 });
        inView(el, () => {
            animate(el, { opacity: 1, y: 0 }, { duration: 0.6, ease });
        }, { amount: 0.2, margin: '0px 0px -10% 0px' });
    });
}
