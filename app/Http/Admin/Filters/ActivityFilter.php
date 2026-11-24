<?php

declare(strict_types=1);

namespace App\Http\Admin\Filters;

use App\Domain\Staff\Staff;
use App\Http\Admin\ActivityEntry;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;

/**
 * Filter log aktivitas (matriks fitur E-26): bagian (nama log), hotel, staf pelaku, dan rentang tanggal catatan. Isian
 * yang tidak sah diabaikan, seperti filter daftar lainnya.
 */
final readonly class ActivityFilter
{
    public function __construct(
        public ?string $area = null,
        public ?int $hotelId = null,
        public ?int $staffId = null,
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $from = FilterInput::date($request->query('from'));
        $to = FilterInput::date($request->query('to'));

        if ($from !== null && $to !== null && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $area = FilterInput::text($request->query('area'));

        return new self(
            area: array_key_exists($area, ActivityEntry::AREAS) ? $area : null,
            hotelId: FilterInput::id($request->query('hotel')),
            staffId: FilterInput::id($request->query('staff')),
            from: $from,
            to: $to,
        );
    }

    public function isActive(): bool
    {
        return $this->area !== null || $this->hotelId !== null || $this->staffId !== null || $this->from !== null || $this->to !== null;
    }

    /**
     * @param  Builder<Activity>  $query
     * @return Builder<Activity>
     */
    public function apply(Builder $query): Builder
    {
        if ($this->area !== null) {
            $query->where('log_name', $this->area);
        }

        if ($this->hotelId !== null) {
            $query->where('properties->hotel_id', $this->hotelId);
        }

        if ($this->staffId !== null) {
            $query->where('causer_type', (new Staff)->getMorphClass())->where('causer_id', $this->staffId);
        }

        // Waktu catatan tersimpan lengkap dengan jam; rentang mencakup seluruh hari terakhirnya.
        if ($this->from !== null) {
            $query->where('created_at', '>=', $this->from->startOfDay());
        }

        if ($this->to !== null) {
            $query->where('created_at', '<', $this->to->addDay()->startOfDay());
        }

        return $query;
    }
}
