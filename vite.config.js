import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { bunny } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js'],
            refresh: true,
            // Font diunduh saat build dan disajikan dari server sendiri, bukan dari pihak ketiga.
            // Plus Jakarta Sans (Tokotype, Jakarta) menggantikan Airbnb Cereal dalam design system ala Airbnb:
            // geometris dan hangat, tetap jelas di ukuran kecil. Lihat docs/design-system.md.
            fonts: [
                bunny('Plus Jakarta Sans', {
                    weights: [400, 500, 600, 700, 800],
                    // Tanpa preload: laravel-vite-plugin 3.2.1 menulis WOFF2 dan WOFF sebagai dua @font-face terpisah
                    // dengan unicode-range yang sama, dan browser memakai yang terakhir (WOFF). WOFF2 yang di-preload
                    // jadi terunduh sia-sia. Aktifkan lagi bila plugin sudah menggabungkan keduanya dalam satu src.
                    preload: false,
                }),
            ],
        }),
        tailwindcss(),
    ],
    build: {
        // Content-Security-Policy (img-src 'self') melarang gambar data:, jadi aset kecil seperti ikon panah
        // pilihan tidak disisipkan ke CSS sebagai data URI, tetapi tetap berkas sendiri di /build/assets.
        assetsInlineLimit: 0,
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
