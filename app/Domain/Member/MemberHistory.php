<?php

declare(strict_types=1);

namespace App\Domain\Member;

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use Illuminate\Database\Eloquent\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Jejak tindakan staf pada akun member di tabel activity_log: menambahkan member dan mengirim tautan password, oleh
 * siapa dan dari hotel mana. Dengan jejak ini staf bisa melihat apakah tautan sudah pernah dikirim.
 */
final class MemberHistory
{
    public const string LOG = 'members';

    public function record(Member $member, MemberEvent $event, Staff $staff, Hotel $hotel): void
    {
        activity(self::LOG)
            ->performedOn($member)
            ->causedBy($staff)
            ->event($event->value)
            ->withProperties(['hotel_id' => $hotel->id])
            ->log($event->description());
    }

    /**
     * Catatan terbaru lebih dulu. Dengan hotel, hanya tindakan dari hotel itu, supaya staf satu hotel tidak mengetahui
     * hubungan tamu dengan hotel lain; tanpa hotel (untuk super admin), semua catatan.
     *
     * @return Collection<int, Activity>
     */
    public function of(Member $member, ?Hotel $hotel, int $limit = 20): Collection
    {
        return Activity::query()
            ->inLog(self::LOG)
            ->forSubject($member)
            ->when($hotel !== null, fn ($query) => $query->where('properties->hotel_id', $hotel?->id))
            ->with('causer')
            ->latest('id')
            ->limit($limit)
            ->get();
    }
}
