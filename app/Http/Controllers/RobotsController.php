<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * robots.txt untuk host yang sedang dibuka.
 *
 * Di luar produksi perayapan tetap dibolehkan. Larangan indeks di sana dipasang lewat tag robots dan
 * header X-Robots-Tag (PreventIndexing), dan mesin pencari hanya bisa membaca tanda itu bila boleh
 * merayapi halamannya. Melarang perayapan justru menyembunyikan tanda noindex, sementara alamat yang
 * ditautkan dari tempat lain tetap bisa muncul di hasil pencarian.
 */
final class RobotsController extends Controller
{
    public function __invoke(): Response
    {
        $lines = config('site.indexable')
            ? [
                'User-agent: *',
                'Disallow: /admin',
                // Tautan ganti bahasa hanya mengubah sesi lalu mengalihkan; tidak perlu dirayapi.
                'Disallow: /lang/',
                '',
                'Sitemap: '.route('sitemap'),
            ]
            : ['User-agent: *', 'Disallow:'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
