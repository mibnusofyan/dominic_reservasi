<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\Hotel\Hotel;
use App\Support\MarkdownPage;
use Illuminate\Contracts\View\View;

/**
 * Kebijakan privasi, berlaku untuk situs grup dan semua situs hotel. Alamatnya sama dengan situs lama
 * (/privacy-policy), yang juga dipakai sebagai tautan kebijakan privasi di konfigurasi login Google.
 *
 * Teksnya ada di resources/content/privacy-policy/{bahasa}.md, supaya bisa diganti tanpa mengubah kode.
 */
final class PrivacyPolicyController extends Controller
{
    private const string DEFAULT_LOCALE = 'id';

    public function __invoke(): View
    {
        $page = MarkdownPage::render((string) file_get_contents($this->contentPath(app()->getLocale())));

        return view('site.privacy', [
            'content' => $page['html'],
            'toc' => $page['toc'],
            // Kontak untuk urusan data pribadi: setiap hotel yang aktif.
            'hotels' => Hotel::query()
                ->where('is_active', true)
                ->with(['domains' => fn ($query) => $query->where('is_primary', true)])
                ->orderBy('id')
                ->get(),
        ]);
    }

    private function contentPath(string $locale): string
    {
        $path = resource_path("content/privacy-policy/{$locale}.md");

        return is_file($path) ? $path : resource_path('content/privacy-policy/'.self::DEFAULT_LOCALE.'.md');
    }
}
