<?php

declare(strict_types=1);

namespace App\Domain\Staff;

use App\Domain\Hotel\Hotel;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Session\Session;

/**
 * Hotel yang sedang dikelola staf di panel admin. Pilihannya disimpan di sesi,
 * dan selalu diperiksa ulang terhadap hotel yang boleh dibuka staf itu.
 */
final class ActiveHotel
{
    private const string SESSION_KEY = 'admin.active_hotel_id';

    public function __construct(private readonly Session $session) {}

    /**
     * Hotel aktif staf. Bila pilihan di sesi kosong atau tidak lagi boleh dibuka,
     * dipakai hotel pertama yang boleh dibuka. Kosong bila staf tidak punya hotel.
     */
    public function for(Staff $staff): ?Hotel
    {
        $hotels = $staff->accessibleHotels();

        return $hotels->firstWhere('id', $this->session->get(self::SESSION_KEY)) ?? $hotels->first();
    }

    /**
     * @throws AuthorizationException bila staf tidak ditugaskan ke hotel itu
     */
    public function switch(Staff $staff, Hotel $hotel): void
    {
        if (! $staff->canAccessHotel($hotel)) {
            throw new AuthorizationException('Anda tidak ditugaskan ke hotel ini.');
        }

        $this->session->put(self::SESSION_KEY, $hotel->id);
    }
}
