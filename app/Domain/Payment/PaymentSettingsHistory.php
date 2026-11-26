<?php

declare(strict_types=1);

namespace App\Domain\Payment;

use App\Domain\Staff\Staff;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Jejak perubahan akun pembayaran di tabel activity_log: siapa mengubahnya, dan apa yang berubah (biaya admin dan batas
 * bayar dari berapa menjadi berapa, akun ditambahkan, kredensial diganti, atau akun dinonaktifkan). Nilai kredensial
 * tidak pernah dicatat. Akun khusus hotel menyimpan hotelnya (properti hotel_id), supaya log aktivitas bisa disaring per
 * hotel; akun untuk semua hotel tidak.
 */
final class PaymentSettingsHistory
{
    public const string LOG = 'payment-settings';

    /**
     * @param  list<string>  $changes
     */
    public function record(PaymentAccount $account, Staff $actor, array $changes, PaymentSettingsEvent $event = PaymentSettingsEvent::Updated): void
    {
        activity(self::LOG)
            ->performedOn($account)
            ->causedBy($actor)
            ->event($event->value)
            ->withProperties(['changes' => $changes] + ($account->hotel_id === null ? [] : ['hotel_id' => $account->hotel_id]))
            ->log($event->description());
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

    /**
     * Penggantian kredensial terakhir setiap akun, menurut id akun.
     *
     * @return array<int, Activity>
     */
    public function lastCredentialChanges(): array
    {
        $entries = Activity::query()->inLog(self::LOG)
            ->whereIn('event', [PaymentSettingsEvent::CredentialsReplaced->value, PaymentSettingsEvent::Created->value])
            ->with('causer')
            ->latest('id')
            ->get();

        $last = [];
        foreach ($entries as $entry) {
            $last[(int) $entry->subject_id] ??= $entry;
        }

        return $last;
    }
}
