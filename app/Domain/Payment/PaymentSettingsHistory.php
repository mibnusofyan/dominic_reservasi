<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Staff\Staff;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Jejak perubahan biaya admin dan batas bayar akun pembayaran di tabel activity_log: siapa mengubahnya, dari berapa
 * menjadi berapa. Kredensial akun tidak pernah dicatat. Akun khusus hotel menyimpan hotelnya (properti hotel_id),
 * supaya log aktivitas bisa disaring per hotel; akun untuk semua hotel tidak.
 */
final class PaymentSettingsHistory
{
    public const string LOG = 'payment-settings';

    /**
     * @param  list<string>  $changes
     */
    public function record(PaymentAccount $account, Staff $actor, array $changes): void
    {
        activity(self::LOG)
            ->performedOn($account)
            ->causedBy($actor)
            ->event('updated')
            ->withProperties(['changes' => $changes] + ($account->hotel_id === null ? [] : ['hotel_id' => $account->hotel_id]))
            ->log('Pengaturan pembayaran diubah');
    }

    /**
     * Catatan semua akun, terbaru lebih dulu.
     *
     * @return Collection<int, Activity>
     */
    public function latest(int $limit = 20): Collection
    {
        return Activity::query()->inLog(self::LOG)->with('causer')->latest('id')->limit($limit)->get();
    }
}
