<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Halaman teks panjang dari berkas Markdown di repositori, seperti kebijakan privasi.
 *
 * HTML mentah di dalam Markdown (termasuk komentar catatan untuk pengembang) dibuang, dan tautan
 * berbahaya seperti "javascript:" ditolak. Setiap judul bagian (##) diberi id untuk daftar isi.
 */
final class MarkdownPage
{
    /**
     * @return array{html: string, toc: list<array{id: string, title: string}>}
     */
    public static function render(string $markdown): array
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        $toc = [];

        $html = (string) preg_replace_callback('~<h2>(.*?)</h2>~s', static function (array $match) use (&$toc): string {
            $title = trim(html_entity_decode(strip_tags($match[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
            $base = Str::slug($title) ?: 'bagian';
            $id = $base;

            for ($suffix = 2; in_array($id, array_column($toc, 'id'), true); $suffix++) {
                $id = $base.'-'.$suffix;
            }

            $toc[] = ['id' => $id, 'title' => $title];

            return '<h2 id="'.e($id).'">'.$match[1].'</h2>';
        }, $html);

        return ['html' => $html, 'toc' => $toc];
    }
}
