/*
 | Slider beranda. Berganti otomatis, berhenti saat disentuh kursor atau fokus keyboard, dan
 | tidak berganti sendiri bila pengunjung meminta gerak dikurangi. Tanpa JavaScript, gambar
 | pertama tetap tampil.
 */
document.querySelectorAll('[data-slider]').forEach((slider) => {
    const slides = [...slider.querySelectorAll('[data-slide]')];

    if (slides.length < 2) {
        return;
    }

    let current = 0;
    let timer = null;

    const show = (index) => {
        current = (index + slides.length) % slides.length;

        slides.forEach((slide, position) => {
            const active = position === current;
            slide.classList.toggle('opacity-0', !active);

            if (active) {
                slide.removeAttribute('aria-hidden');
            } else {
                slide.setAttribute('aria-hidden', 'true');
            }
        });
    };

    const stop = () => {
        clearInterval(timer);
        timer = null;
    };

    const start = () => {
        if (timer === null && !window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
            timer = setInterval(() => show(current + 1), 6000);
        }
    };

    slider.querySelector('[data-slider-prev]')?.addEventListener('click', () => show(current - 1));
    slider.querySelector('[data-slider-next]')?.addEventListener('click', () => show(current + 1));

    slider.addEventListener('mouseenter', stop);
    slider.addEventListener('mouseleave', start);
    slider.addEventListener('focusin', stop);
    slider.addEventListener('focusout', start);

    start();
});
