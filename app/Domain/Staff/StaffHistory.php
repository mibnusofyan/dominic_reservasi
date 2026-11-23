<?php

declare(strict_types=1);

namespace App\Domain\Staff;

use Illuminate\Database\Eloquent\Collection;
use Spatie\Activitylog\Models\Activity;

/**
 * Jejak perubahan akun staf di tabel activity_log: siapa membuat akun, mengubah hak aksesnya, atau mengirim tautan
 * password. Perubahan hak akses dicatat sebagai daftar perubahan yang bisa dibaca, misalnya "Posisi: A → B".
 */
final class StaffHistory
{
    public const string LOG = 'staff';

    /**
     * @param  list<string>  $changes
     */
    public function record(Staff $subject, StaffEvent $event, Staff $actor, array $changes = []): void
    {
        activity(self::LOG)
            ->performedOn($subject)
            ->causedBy($actor)
            ->event($event->value)
            ->withProperties($changes === [] ? [] : ['changes' => $changes])
            ->log($event->description());
    }

    /**
     * Catatan terbaru lebih dulu.
     *
     * @return Collection<int, Activity>
     */
    public function of(Staff $subject, int $limit = 20): Collection
    {
        return Activity::query()->inLog(self::LOG)->forSubject($subject)->with('causer')->latest('id')->limit($limit)->get();
    }
}
