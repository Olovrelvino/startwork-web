import { animate, hover, inView, stagger } from 'motion';

// Animasi masuk + hover untuk kartu landing page (guest maupun login: view-nya sama).
if (!window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
    const groups = [
        'section[aria-labelledby="home-features-title"] a.group',
        'section[aria-labelledby="latest-jobs-title"] article',
        'section[aria-labelledby="latest-articles-title"] a.jobseeker-article-card',
        '.sw-reviews-section .sw-review-card',
    ];
    const ease = [0.22, 1, 0.36, 1];

    for (const selector of groups) {
        const cards = [...document.querySelectorAll(selector)];
        if (!cards.length) continue;

        // data-motion-card mematikan animasi/transform CSS lama agar tidak bentrok (lihat app.css).
        cards.forEach((card) => card.setAttribute('data-motion-card', ''));
        animate(cards, { opacity: 0, y: 28 }, { duration: 0 });

        inView(cards[0].parentElement, () => {
            animate(cards, { opacity: 1, y: 0 }, { duration: 0.6, delay: stagger(0.09), ease });
        }, { amount: 0.15 });

        hover(cards, (card) => {
            animate(card, { y: -6, scale: 1.015 }, { type: 'spring', stiffness: 320, damping: 22 });
            return () => animate(card, { y: 0, scale: 1 }, { type: 'spring', stiffness: 320, damping: 26 });
        });
    }
}
