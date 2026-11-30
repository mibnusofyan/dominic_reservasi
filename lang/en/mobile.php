<?php

declare(strict_types=1);

// Teks API aplikasi mobile (app/Http/Api/Mobile).
return [
    // Pesan bawaan setiap kode galat (ErrorCode). Aplikasi bercabang menurut kodenya; pesannya ditampilkan ke tamu.
    'errors' => [
        'VALIDATION_FAILED' => 'Some details are missing or invalid.',
        'UNAUTHENTICATED' => 'Please sign in first.',
        'ACCESS_KEY_INVALID' => 'This app is not allowed to use this service.',
        'FORBIDDEN' => 'Access denied.',
        'NOT_FOUND' => 'The data was not found.',
        'METHOD_NOT_ALLOWED' => 'This HTTP method is not supported for this endpoint.',
        'RATE_LIMITED' => 'Too many requests. Please try again shortly.',
        'BAD_REQUEST' => 'The request could not be processed.',
        'SERVER_ERROR' => 'Something went wrong on the server.',
        'MOBILE_API_DISABLED' => 'The app service is not available yet.',
        'SERVICE_UNAVAILABLE' => 'The service is temporarily unavailable. Please try again later.',
    ],

    'attributes' => [
        'hotel_id' => 'hotel',
        'check_in' => 'check-in date',
        'check_out' => 'check-out date',
        'rooms' => 'number of rooms',
        'guests' => 'number of guests',
        'sort' => 'sort order',
        'page' => 'page',
        'per_page' => 'page size',
    ],

    'validation' => [
        'check_in_past' => 'The check-in date has passed.',
        'check_out_order' => 'The check-out date must be after the check-in date.',
        'max_nights' => 'A stay can last at most :max nights.',
    ],
];
