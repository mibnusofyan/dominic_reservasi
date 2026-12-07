<?php

declare(strict_types=1);

use App\Support\PlainText;

it('mengubah HTML editor lama menjadi teks biasa, dengan baris dan paragraf tetap ada', function (string $html, string $expected): void {
    expect(PlainText::fromLegacyHtml($html))->toBe($expected);
})->with([
    // Baris baru di sumber HTML hanyalah spasi; baris baru yang tampil berasal dari <br> dan akhir paragraf.
    'baris dari br' => ["<p>Standard 2 Bed (Room Only)<br />\r\nLuas Kamar 20m</p>", "Standard 2 Bed (Room Only)\nLuas Kamar 20m"],
    'paragraf' => ["<p>Luas : 24 m2</p>\r\n\r\n<p>Pemandangan kota &amp; kolam&nbsp;renang</p>", "Luas : 24 m2\n\nPemandangan kota & kolam renang"],
    'daftar' => ["<p><strong>Fasilitas</strong></p>\r\n<ul>\r\n\t<li>Wi-Fi</li>\r\n\t<li>TV kabel</li>\r\n</ul>\r\n<p>Sarapan untuk dua orang</p>",
        "Fasilitas\n\nWi-Fi\nTV kabel\n\nSarapan untuk dua orang"],
    'spasi berlebih' => ['<div>  Kamar   dengan <em>balkon</em>  </div>', 'Kamar dengan balkon'],
    // Tanda "<" yang bukan tag tetap ada, tidak terpotong seperti pada strip_tags().
    'tanda lebih kecil di teks bertag' => ['<p>Gratis untuk anak <12 tahun</p>', 'Gratis untuk anak <12 tahun'],
    'komentar dan tag Word' => ['<p class="MsoNormal">Kamar<o:p></o:p><!-- [if gte mso 9]>x<![endif] --></p>', 'Kamar'],
    // Teks yang tampil sebagai tag di situs lama tetap tertulis sebagai entitas, supaya hasilnya tidak bertag lagi.
    'tag yang ditulis sebagai teks' => ['<p>Ketik &lt;b&gt; untuk huruf tebal</p>', 'Ketik &lt;b&gt; untuk huruf tebal'],
]);

it('menjadikan teks yang hanya berisi tag null', function (): void {
    expect(PlainText::fromLegacyHtml('<p>&nbsp;</p>'))->toBeNull()
        ->and(PlainText::fromLegacyHtml("<p><br />\r\n</p>"))->toBeNull();
});

it('tidak mengubah teks yang tidak bertag', function (?string $text): void {
    expect(PlainText::fromLegacyHtml($text))->toBe($text);
})->with([
    'teks biasa dengan baris baru' => ["Kamar luas\r\nBalkon & taman"],
    'tanda lebih kecil' => ['Harga < Rp500.000 untuk anak <12 tahun'],
    'entitas tanpa tag' => ['Kopi &amp; teh'],
    'kosong' => [null],
]);

it('tidak mengubah apa pun bila dijalankan ulang pada hasilnya', function (string $html): void {
    $once = PlainText::fromLegacyHtml($html);

    expect(PlainText::fromLegacyHtml($once))->toBe($once);
})->with([
    ["<p>Standard 2 Bed (Room Only)<br />\r\nLuas Kamar 20m</p>"],
    ['<p>Ketik &lt;b&gt; untuk huruf tebal &amp;lt;i&amp;gt;</p>'],
    ['<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>'],
]);
