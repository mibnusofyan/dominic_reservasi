<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Member\AuthCodePurpose;
use App\Domain\Member\Member;
use App\Notifications\MemberEmailCode;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use RuntimeException;

/**
 * Data akun tetap untuk tes dan contoh kontrak akun API mobile (docs/mobile/KONTRAK-API.md §4). Id ditulis eksplisit,
 * karena auto-increment MariaDB tidak ikut mundur saat transaksi tes dibatalkan.
 */
final class MobileAccount
{
    public const int MEMBER_ID = 7001;

    public const string EMAIL = 'rina@example.test';

    public const string PASSWORD = 'rahasia-rina-1';

    /** device_id contoh, seperti UUID v4 yang dibuat aplikasi. */
    public const string DEVICE = '6f1c2a9e-4b7d-4c1a-9e2f-0a1b2c3d4e5f';

    public const string OTHER_DEVICE = 'b2d4f6a8-1c3e-4f5a-8b7c-9d0e1f2a3b4c';

    /**
     * Negara contoh dengan id yang sama dengan data acuan (database/seeders/data/countries.php).
     */
    public static function countries(): void
    {
        $now = now();

        DB::table('countries')->insert([
            ['id' => 100, 'iso2' => 'ID', 'iso3' => 'IDN', 'name' => 'Indonesia', 'phone_code' => '+62', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 192, 'iso2' => 'SG', 'iso3' => 'SGP', 'name' => 'Singapore', 'phone_code' => '+65', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 226, 'iso2' => 'US', 'iso3' => 'USA', 'name' => 'United States', 'phone_code' => '+1', 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    /**
     * Member contoh: terdaftar dan terverifikasi, dengan password. Butuh countries().
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function member(array $attributes = []): Member
    {
        return Member::factory()->create([
            'id' => self::MEMBER_ID,
            'email' => self::EMAIL,
            'password' => self::PASSWORD,
            'first_name' => 'Rina',
            'last_name' => 'Wulandari',
            'phone' => '0812-3456-7890',
            'country_id' => 100,
            'accepts_marketing' => true,
            'email_verified_at' => '2026-10-01 10:00:00',
            'joined_at' => '2026-10-01',
            ...$attributes,
        ]);
    }

    /**
     * Teks token Bearer untuk member di satu perangkat, berlaku 30 hari seperti token dari login.
     */
    public static function token(Member $member, string $device = self::DEVICE): string
    {
        return $member->createToken($device, ['*'], now()->addDays(30))->plainTextToken;
    }

    /**
     * Kode terakhir yang dikirim ke member untuk tujuan itu, dari Notification::fake().
     */
    public static function sentCode(Member $member, AuthCodePurpose $purpose): string
    {
        $notification = Notification::sent($member, MemberEmailCode::class)
            ->filter(static fn (MemberEmailCode $notification): bool => $notification->purpose === $purpose)
            ->last();

        if (! $notification instanceof MemberEmailCode) {
            throw new RuntimeException("Tidak ada kode {$purpose->value} yang dikirim ke member {$member->id}.");
        }

        return $notification->code;
    }

    /**
     * Kode 6 digit yang pasti berbeda dengan kode yang dikirim.
     */
    public static function wrongCode(string $code): string
    {
        return $code === '000000' ? '111111' : '000000';
    }
}
