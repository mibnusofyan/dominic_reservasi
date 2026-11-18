<?php

declare(strict_types=1);

namespace App\Http\Admin\Filters;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Catalog\Room;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Throwable;

/**
 * Filter daftar booking di panel admin (matriks fitur E-05): kata kunci (kode, nama, email, atau telepon tamu), status,
 * tipe kamar, dan rentang salah satu tanggal (booking, check-in, atau check-out). Isian yang tidak sah diabaikan, jadi
 * alamat yang diketik atau disunting tangan tidak pernah berakhir dengan galat.
 */
final readonly class BookingFilter
{
    /** Tanggal yang bisa disaring. */
    public const array DATE_FIELDS = [
        'created' => 'Tanggal booking',
        'check_in' => 'Check-in',
        'check_out' => 'Check-out',
    ];

    public const int MAX_KEYWORD = 100;

    public function __construct(
        public string $keyword = '',
        public ?BookingStatus $status = null,
        public ?int $roomTypeId = null,
        public string $dateField = 'created',
        public ?CarbonImmutable $from = null,
        public ?CarbonImmutable $to = null,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $from = self::date($request->query('from'));
        $to = self::date($request->query('to'));

        if ($from !== null && $to !== null && $from->gt($to)) {
            [$from, $to] = [$to, $from];
        }

        $dateField = self::text($request->query('date'));
        $roomType = self::text($request->query('room_type'));

        return new self(
            keyword: mb_substr(trim((string) preg_replace('/\s+/u', ' ', self::text($request->query('q')))), 0, self::MAX_KEYWORD),
            status: BookingStatus::tryFrom(self::text($request->query('status'))),
            roomTypeId: ctype_digit($roomType) && (int) $roomType > 0 ? (int) $roomType : null,
            dateField: array_key_exists($dateField, self::DATE_FIELDS) ? $dateField : 'created',
            from: $from,
            to: $to,
        );
    }

    public function isActive(): bool
    {
        return $this->keyword !== '' || $this->status !== null || $this->roomTypeId !== null || $this->from !== null || $this->to !== null;
    }

    /**
     * @param  Builder<Booking>  $query
     * @return Builder<Booking>
     */
    public function apply(Builder $query): Builder
    {
        if ($this->keyword !== '') {
            $this->applyKeyword($query);
        }

        if ($this->status !== null) {
            $query->where('status', $this->status);
        }

        if ($this->roomTypeId !== null) {
            // Kamar yang sudah dihapus tetap dihitung, karena booking lamanya tetap memakai tipe kamar itu.
            $rooms = Room::withTrashed()->where('room_type_id', $this->roomTypeId)->select('id');
            $query->whereHas('rooms', fn (Builder $lines) => $lines->whereIn('room_id', $rooms));
        }

        $this->applyDates($query);

        return $query;
    }

    /**
     * @param  Builder<Booking>  $query
     */
    private function applyKeyword(Builder $query): void
    {
        $like = '%'.addcslashes($this->keyword, '\\%_').'%';
        $phones = self::phoneVariants($this->keyword);

        $query->where(function (Builder $match) use ($like, $phones): void {
            $match->where('code', 'like', $like)
                ->orWhere('guest_name', 'like', $like)
                ->orWhere('guest_email', 'like', $like)
                ->orWhere('guest_phone', 'like', $like);

            // Telepon dicocokkan tanpa spasi dan tanda baca, dengan awalan 0 maupun 62.
            foreach ($phones as $digits) {
                $match->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(guest_phone, ' ', ''), '-', ''), '+', ''), '.', '') LIKE ?", ['%'.$digits.'%']);
            }
        });
    }

    /**
     * @param  Builder<Booking>  $query
     */
    private function applyDates(Builder $query): void
    {
        if ($this->dateField === 'created') {
            // Waktu booking tersimpan lengkap dengan jam; rentang mencakup seluruh hari terakhirnya.
            if ($this->from !== null) {
                $query->where('created_at', '>=', $this->from->startOfDay());
            }
            if ($this->to !== null) {
                $query->where('created_at', '<', $this->to->addDay()->startOfDay());
            }

            return;
        }

        $column = $this->dateField === 'check_in' ? 'check_in_date' : 'check_out_date';

        if ($this->from !== null) {
            $query->where($column, '>=', $this->from->toDateString());
        }
        if ($this->to !== null) {
            $query->where($column, '<=', $this->to->toDateString());
        }
    }

    /**
     * Bentuk angka telepon yang dicari, hanya bila kata kuncinya berupa nomor, supaya kode booking yang memuat angka tidak
     * ikut dicocokkan sebagai telepon.
     *
     * @return list<string>
     */
    private static function phoneVariants(string $keyword): array
    {
        $digits = (string) preg_replace('/\D+/', '', $keyword);

        if (strlen($digits) < 6 || preg_match('/^[\d\s().+-]+$/', $keyword) !== 1) {
            return [];
        }

        return match (true) {
            str_starts_with($digits, '62') => [$digits, '0'.substr($digits, 2)],
            str_starts_with($digits, '0') => [$digits, '62'.substr($digits, 1)],
            default => [$digits],
        };
    }

    private static function text(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }

    private static function date(mixed $value): ?CarbonImmutable
    {
        $text = self::text($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $text) !== 1) {
            return null;
        }

        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $text);
        } catch (Throwable) {
            return null;
        }

        // Tanggal yang tidak ada, misalnya 2026-02-31, ditolak alih-alih digeser ke bulan berikutnya.
        return $date !== null && $date->format('Y-m-d') === $text ? $date : null;
    }
}
