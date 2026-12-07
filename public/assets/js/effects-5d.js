/**
 * Playspots - 5D Interactive Depth, Parallax Tilt, Spotlight & Scroll Reveals.
 * Zero external dependencies; respects prefers-reduced-motion.
 */
(() => {
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const isFinePointer = window.matchMedia('(pointer: fine)').matches;

    // 1. 3D/5D Tilt + Cursor Spotlight Glare
    function bindTiltCard(el, maxTiltDeg = 7, scale = 1.015) {
        if (!el || el.dataset.tiltBound === '1' || reducedMotion || !isFinePointer) return;
        el.dataset.tiltBound = '1';

        el.addEventListener('pointermove', (ev) => {
            const rect = el.getBoundingClientRect();
            const px = (ev.clientX - rect.left) / Math.max(1, rect.width);
            const py = (ev.clientY - rect.top) / Math.max(1, rect.height);
            const rx = (0.5 - py) * (maxTiltDeg * 2);
            const ry = (px - 0.5) * (maxTiltDeg * 2);

            el.style.setProperty('--mx', `${(px * 100).toFixed(1)}%`);
            el.style.setProperty('--my', `${(py * 100).toFixed(1)}%`);
            el.style.transform = `perspective(1000px) rotateX(${rx.toFixed(2)}deg) rotateY(${ry.toFixed(2)}deg) scale3d(${scale}, ${scale}, ${scale})`;
        });

        el.addEventListener('pointerleave', () => {
            el.style.transform = '';
        });
    }

    function bindAllTiltElements() {
        const heroCard = document.getElementById('hero-card-5d');
        if (heroCard) bindTiltCard(heroCard, 9, 1.02);

        document.querySelectorAll('.tilt-card-5d').forEach((card) => {
            bindTiltCard(card, 5, 1.012);
        });
    }

    // 2. Scroll Reveal Observer
    function initReveals() {
        const els = document.querySelectorAll('.reveal-5d');
        if (reducedMotion || !('IntersectionObserver' in window)) {
            els.forEach((el) => el.classList.add('is-visible'));
            return;
        }

        const obs = new IntersectionObserver((entries) => {
            entries.forEach((entry) => {
                if (entry.isIntersecting) {
                    entry.target.classList.add('is-visible');
                    obs.unobserve(entry.target);
                }
            });
        }, { threshold: 0.12 });

        els.forEach((el) => obs.observe(el));
    }

    bindAllTiltElements();
    initReveals();

    // Automatically enhance dynamically rendered turf cards
    const grid = document.getElementById('turf-grid');
    if (grid && 'MutationObserver' in window) {
        const mut = new MutationObserver(() => {
            grid.querySelectorAll('.turf-card').forEach((card) => {
                card.classList.add('tilt-card-5d');
            });
            bindAllTiltElements();
        });
        mut.observe(grid, { childList: true });
    }
})();
