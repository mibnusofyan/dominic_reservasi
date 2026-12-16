<?php

declare(strict_types=1);

/*
| Konfigurasi dompdf untuk pembuatan PDF invoice (InvoiceController dan InvoicePdf).
|
| Folder berkas sementara (temp_dir) diarahkan ke dalam storage, bukan sys_get_temp_dir() (/tmp): saat penanaman
| sebagian huruf (isFontSubsettingEnabled) aktif, Cpdf membuat berkas sementara dengan tempnam(); di server yang
| membatasi open_basedir ke folder situs, /tmp tidak dapat ditulis sehingga tempnam() gagal dan php-font-lib melempar
| ValueError ("Path must not be empty").
*/
return [

    'show_warnings' => false,

    'public_path' => null,

    'convert_entities' => true,

    'options' => [
        'font_dir' => storage_path('fonts'),

        'font_cache' => storage_path('fonts'),

        'temp_dir' => storage_path('framework/dompdf'),

        'chroot' => realpath(base_path()) ?: base_path(),

        'allowed_protocols' => [
            'data://' => ['rules' => []],
            'file://' => ['rules' => []],
            'http://' => ['rules' => []],
            'https://' => ['rules' => []],
        ],

        'artifactPathValidation' => null,

        'log_output_file' => null,

        'enable_font_subsetting' => false,

        'pdf_backend' => 'CPDF',

        'default_media_type' => 'screen',

        'default_paper_size' => 'a4',

        'default_paper_orientation' => 'portrait',

        'default_font' => 'serif',

        'dpi' => 96,

        'enable_php' => false,

        'enable_javascript' => true,

        'enable_remote' => false,

        'allowed_remote_hosts' => null,

        'font_height_ratio' => 1.1,

        'enable_html5_parser' => true,
    ],

];
