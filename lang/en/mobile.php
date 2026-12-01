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
        'INVALID_CREDENTIALS' => 'The email or password is incorrect.',
        'GOOGLE_TOKEN_INVALID' => 'Signing in with Google did not work. Please try again.',
        'GOOGLE_EMAIL_UNVERIFIED' => 'Google has not verified the email of your Google account.',
        'ACCOUNT_UNAVAILABLE' => 'This account is not active.',
        'EMAIL_ALREADY_VERIFIED' => 'Your email is already verified.',
        'CODE_INVALID' => 'The code is incorrect.',
        'CODE_EXPIRED' => 'The code is no longer valid. Request a new one.',
        'PROVIDER_UNAVAILABLE' => 'Google cannot be reached right now. Please try again later.',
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
        'email' => 'email',
        'password' => 'password',
        'current_password' => 'current password',
        'first_name' => 'first name',
        'last_name' => 'last name',
        'phone' => 'phone number',
        'country_id' => 'country',
        'privacy' => 'privacy policy consent',
        'accepts_marketing' => 'promotional email consent',
        'code' => 'code',
        'device_id' => 'device ID',
        'id_token' => 'Google token',
    ],

    'validation' => [
        'check_in_past' => 'The check-in date has passed.',
        'check_out_order' => 'The check-out date must be after the check-in date.',
        'max_nights' => 'A stay can last at most :max nights.',
        'code_format' => 'The code is 6 digits.',
    ],

    'account' => [
        'code_cooldown' => '{1} You can request a new code in 1 second.|[2,*] You can request a new code in :seconds seconds.',
        'register_again' => 'No sign-up for this email was found in the last 24 hours. Please sign up again.',
        'no_email' => 'This account has no email yet. Add one in your profile on the website.',
        'google_unavailable' => 'Signing in with Google is not available in the app yet.',
    ],

    'code_mail' => [
        'greeting' => 'Hello,',
        'expiry' => 'This code is valid for :minutes minutes. Do not share it with anyone, including people who say they are hotel staff.',
        'register' => [
            'subject' => 'Your sign-up verification code',
            'intro' => 'Enter this code in the :app app to finish signing up:',
            'ignore' => 'If you did not sign up, ignore this email.',
        ],
        'reset_password' => [
            'subject' => 'Your code to set a password',
            'intro' => 'Enter this code in the :app app to set a new password:',
            'ignore' => 'If you did not ask for this, ignore this email. Your password has not changed.',
        ],
        'verify_email' => [
            'subject' => 'Your email verification code',
            'intro' => 'Enter this code in the :app app to verify your email:',
            'ignore' => 'If you did not ask for this, ignore this email.',
        ],
    ],
];
