<?php

declare(strict_types=1);

use App\Domain\Member\Member;
use App\Domain\Staff\Staff;

return [

    /*
    | Dua jenis pengguna dengan guard terpisah: member (tamu, situs publik) dan staff (panel admin).
    | Login sebagai member tidak memberi akses apa pun ke panel admin, dan sebaliknya.
    */

    'defaults' => [
        'guard' => 'member',
        'passwords' => 'members',
    ],

    'guards' => [
        'member' => [
            'driver' => 'session',
            'provider' => 'members',
        ],
        'staff' => [
            'driver' => 'session',
            'provider' => 'staff',
        ],
        // Member di API aplikasi mobile, lewat token Bearer Sanctum (config/sanctum.php). Hanya token milik member yang
        // diterima; sesi situs tidak pernah dipakai.
        'mobile' => [
            'driver' => 'sanctum',
            'provider' => 'members',
        ],
    ],

    'providers' => [
        // Penyedia khusus yang juga menerima password MD5 dari sistem lama (MemberUserProvider).
        'members' => [
            'driver' => 'members',
            'model' => Member::class,
        ],
        'staff' => [
            'driver' => 'eloquent',
            'model' => Staff::class,
        ],
    ],

    'passwords' => [
        'members' => [
            'provider' => 'members',
            'table' => 'member_password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
        'staff' => [
            'provider' => 'staff',
            'table' => 'staff_password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
    ],

    'password_timeout' => 10800,

    // Masa berlaku tautan verifikasi email member, dalam menit.
    'verification' => [
        'expire' => 60,
    ],

];
