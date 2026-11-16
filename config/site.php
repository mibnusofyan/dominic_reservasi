<?php

declare(strict_types=1);

return [

    /*
    | Bahasa situs publik: kode → nama yang ditampilkan di pemilih bahasa.
    | Bahasa bawaan diatur lewat APP_LOCALE (Indonesia). Pilihan bahasa disimpan di sesi, bukan di alamat,
    | sehingga mesin pencari hanya mengindeks versi bahasa Indonesia (diputuskan 16 November 2026).
    */
    'locales' => [
        'id' => 'Indonesia',
        'en' => 'English',
    ],

    /*
    | Boleh diindeks mesin pencari. Bawaannya hanya di produksi. Lokal dan staging diberi tanda noindex lewat
    | tag robots dan header X-Robots-Tag; robots.txt di sana tetap membolehkan perayapan supaya tanda itu
    | terbaca. Staging sebaiknya juga dilindungi kata sandi, karena memuat salinan data produksi.
    */
    'indexable' => (bool) env('SITE_INDEXABLE', env('APP_ENV') === 'production'),

];
