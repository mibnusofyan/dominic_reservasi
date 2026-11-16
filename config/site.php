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
    | Boleh diindeks mesin pencari. Bawaannya hanya di produksi; lokal dan staging dilarang diindeks
    | lewat tag robots, header X-Robots-Tag, dan robots.txt.
    */
    'indexable' => (bool) env('SITE_INDEXABLE', env('APP_ENV') === 'production'),

];
