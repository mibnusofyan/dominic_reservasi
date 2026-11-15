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
            // Lato untuk teks, Raleway untuk judul: sama dengan situs lama.
            fonts: [
                bunny('Lato', {
                    weights: [400, 700, 900],
                }),
                bunny('Raleway', {
                    weights: [500, 700],
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
