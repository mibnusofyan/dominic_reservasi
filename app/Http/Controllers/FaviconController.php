<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Hotel\CurrentHotel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Favicon di /favicon.ico untuk host yang sedang dibuka.
 *
 * Setiap subdomain hotel menyajikan favicon dari logonya sendiri, sedangkan situs grup (dan hotel yang belum punya
 * logo) memakai ikon grup. Berkas statis public/favicon.ico sengaja dihapus supaya permintaan /favicon.ico diteruskan
 * ke controller ini, sama seperti robots.txt.
 */
final class FaviconController extends Controller
{
    public const string GROUP_PATH = 'favicon-group.png';

    public function __invoke(CurrentHotel $currentHotel): BinaryFileResponse
    {
        $hotel = $currentHotel->get();
        $hotel?->loadMissing('media');

        $file = $hotel?->faviconFile() ?? [
            'path' => public_path(self::GROUP_PATH),
            'type' => 'image/png',
        ];

        $response = response()->file($file['path'], ['Content-Type' => $file['type']]);
        $response->setPublic()->setMaxAge(86_400);

        return $response;
    }
}
