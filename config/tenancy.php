<?php

declare(strict_types=1);

return [

    /*
    | Host situs grup (landing), dipisah koma. Host lain dicari di tabel hotel_domains.
    | Produksi: dominicgroups.com,www.dominicgroups.com
    */
    'landing_hosts' => array_values(array_filter(array_map(
        static fn (string $host): string => strtolower(trim($host)),
        explode(',', (string) env('LANDING_HOSTS', 'localhost,127.0.0.1')),
    ))),

];
