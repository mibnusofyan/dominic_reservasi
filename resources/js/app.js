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

    const dots = [...slider.querySelectorAll('[data-slider-dot]')];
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

        dots.forEach((dot, position) => dot.setAttribute('aria-current', position === current ? 'true' : 'false'));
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

    // Titik penanda foto hanya berguna dengan JavaScript, jadi baru ditampilkan di sini.
    dots.forEach((dot, position) => dot.addEventListener('click', () => show(position)));
    slider.querySelector('[data-slider-dots]')?.removeAttribute('hidden');

    slider.addEventListener('mouseenter', stop);
    slider.addEventListener('mouseleave', start);
    slider.addEventListener('focusin', stop);
    slider.addEventListener('focusout', start);

    start();
});

/*
 | Menu tarik-turun berbasis <details>: hanya satu yang terbuka, tertutup saat klik di luar atau Escape.
 */
const dropdowns = [...document.querySelectorAll('details[data-dropdown]')];

dropdowns.forEach((dropdown) => {
    dropdown.addEventListener('toggle', () => {
        if (dropdown.open) {
            dropdowns.forEach((other) => {
                if (other !== dropdown) {
                    other.open = false;
                }
            });
        }
    });
});

document.addEventListener('click', (event) => {
    dropdowns.forEach((dropdown) => {
        if (dropdown.open && !dropdown.contains(event.target)) {
            dropdown.open = false;
        }
    });
});

document.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape') {
        return;
    }

    dropdowns.forEach((dropdown) => {
        if (dropdown.open) {
            dropdown.open = false;
            dropdown.querySelector('summary')?.focus();
        }
    });
});

/*
 | Pilihan yang langsung mengirim formulirnya saat diganti, misalnya pilihan hotel di panel admin. Tanpa JavaScript,
 | formulirnya punya tombol kirim di <noscript>. Dipasang di sini, bukan lewat atribut onchange, karena
 | Content-Security-Policy melarang JavaScript inline.
 */
document.addEventListener('change', (event) => {
    const field = event.target;

    if (field instanceof HTMLSelectElement && field.matches('[data-submit-on-change]')) {
        field.form?.requestSubmit();
    }
});

/*
 | Lightbox foto. Tautan dengan data-lightbox="kelompok" dibuka di <dialog>; tombol panah dan tombol
 | kiri/kanan berpindah antarfoto dalam kelompok yang sama. Tanpa JavaScript, tautan membuka berkas gambarnya.
 */
const lightbox = document.getElementById('lightbox');

if (lightbox) {
    const image = lightbox.querySelector('[data-lightbox-image]');
    const caption = lightbox.querySelector('[data-lightbox-caption]');
    const counter = lightbox.querySelector('[data-lightbox-counter]');
    const previous = lightbox.querySelector('[data-lightbox-prev]');
    const next = lightbox.querySelector('[data-lightbox-next]');
    let items = [];
    let index = 0;

    const show = (position) => {
        index = (position + items.length) % items.length;
        const link = items[index];
        const text = link.dataset.caption || '';

        image.src = link.href;
        image.alt = text;
        caption.textContent = text;
        counter.textContent = items.length > 1
            ? lightbox.dataset.counter.replace(':current', index + 1).replace(':total', items.length)
            : '';
        previous.hidden = items.length < 2;
        next.hidden = items.length < 2;
    };

    document.addEventListener('click', (event) => {
        const link = event.target.closest('a[data-lightbox]');

        // Klik dengan tombol pengubah (buka di tab baru) dibiarkan seperti biasa.
        if (!link || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }

        event.preventDefault();
        items = [...document.querySelectorAll('a[data-lightbox]')].filter((item) => item.dataset.lightbox === link.dataset.lightbox);
        show(items.indexOf(link));
        lightbox.showModal();
    });

    previous.addEventListener('click', () => show(index - 1));
    next.addEventListener('click', () => show(index + 1));
    lightbox.querySelector('[data-lightbox-close]').addEventListener('click', () => lightbox.close());

    lightbox.addEventListener('keydown', (event) => {
        if (event.key === 'ArrowLeft' && items.length > 1) {
            show(index - 1);
        } else if (event.key === 'ArrowRight' && items.length > 1) {
            show(index + 1);
        }
    });

    // Klik di area gelap di luar foto menutup lightbox.
    lightbox.addEventListener('click', (event) => {
        if (event.target === lightbox) {
            lightbox.close();
        }
    });

    lightbox.addEventListener('close', () => image.removeAttribute('src'));
}

/*
 | Tombol "Tampilkan semua foto" (data-lightbox-open="kelompok") membuka penampil foto di foto pertama kelompok itu.
 | Tanpa JavaScript, tombolnya adalah tautan biasa ke berkas foto pertama.
 */
document.addEventListener('click', (event) => {
    const opener = event.target.closest('[data-lightbox-open]');

    if (!opener || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
        return;
    }

    const first = [...document.querySelectorAll('a[data-lightbox]')].find((link) => link.dataset.lightbox === opener.dataset.lightboxOpen);

    if (first) {
        event.preventDefault();
        first.click();
    }
});

/*
 | Isian tanggal di bilah cari: klik di mana saja pada isian langsung membuka kalender, bukan hanya pada ikonnya.
 */
document.addEventListener('click', (event) => {
    const input = event.target.closest('input[type="date"][data-picker]');

    if (input && typeof input.showPicker === 'function') {
        try {
            input.showPicker();
        } catch {
            // Browser menolak (misalnya isian dinonaktifkan): biarkan perilaku bawaannya.
        }
    }
});
