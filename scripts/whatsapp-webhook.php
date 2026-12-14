<?php

declare(strict_types=1);

// Router khusus tunnel demo. Semua path lain, termasuk berkas statis, berhenti di sini.
if (PHP_SAPI !== 'cli-server'
    || parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) !== '/webhooks/whatsapp'
    || ! in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'POST'], true)) {
    http_response_code(404);

    return;
}

$_SERVER['HTTP_ACCEPT'] = 'application/json';
$_SERVER['SCRIPT_NAME'] = '/index.php';
$_SERVER['SCRIPT_FILENAME'] = __DIR__.'/../public/index.php';

require __DIR__.'/../public/index.php';
