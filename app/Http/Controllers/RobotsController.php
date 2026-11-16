<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Response;

/**
 * robots.txt untuk host yang sedang dibuka. Di luar produksi seluruh situs dilarang dirayapi.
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
            : ['User-agent: *', 'Disallow: /'];

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }
}
