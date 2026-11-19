<?php

declare(strict_types=1);

namespace App\Http\Admin\Filters;

use App\Domain\Member\Member;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filter daftar member di panel admin (matriks fitur E-19): kata kunci (nama, email, atau telepon), dan bagi super admin
 * pilihan untuk melihat semua member, bukan hanya tamu hotel aktif. Isian yang tidak sah diabaikan, seperti filter
 * daftar booking.
 */
final readonly class MemberFilter
{
    public const int MAX_KEYWORD = 100;

    public function __construct(
        public string $keyword = '',
        public bool $all = false,
    ) {}

    /**
     * @param  bool  $allowAll  staf boleh melihat semua member (super admin); bila tidak, pilihan itu diabaikan
     */
    public static function fromRequest(Request $request, bool $allowAll): self
    {
        $keyword = $request->query('q');

        return new self(
            keyword: mb_substr(trim((string) preg_replace('/\s+/u', ' ', is_string($keyword) ? $keyword : '')), 0, self::MAX_KEYWORD),
            all: $allowAll && $request->query('scope') === 'all',
        );
    }

    public function isActive(): bool
    {
        return $this->keyword !== '' || $this->all;
    }

    /**
     * @param  Builder<Member>  $query
     * @return Builder<Member>
     */
    public function apply(Builder $query): Builder
    {
        if ($this->keyword === '') {
            return $query;
        }

        $like = '%'.addcslashes($this->keyword, '\\%_').'%';
        $phones = PhoneNumber::searchVariants($this->keyword);

        return $query->where(function (Builder $match) use ($like, $phones): void {
            // Nama dicari sebagai nama lengkap, supaya "Budi Santoso" cocok walau tersimpan sebagai nama depan dan belakang.
            $match->whereRaw("CONCAT_WS(' ', first_name, last_name) LIKE ?", [$like])
                ->orWhere('email', 'like', $like)
                ->orWhere('phone', 'like', $like);

            // Telepon dicocokkan tanpa spasi dan tanda baca, dengan awalan 0 maupun 62, sama dengan daftar booking.
            foreach ($phones as $digits) {
                $match->orWhereRaw(PhoneNumber::digitsSql('phone').' LIKE ?', ['%'.$digits.'%']);
            }
        });
    }
}
