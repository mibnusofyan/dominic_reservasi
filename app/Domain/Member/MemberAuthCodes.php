<?php

declare(strict_types=1);

namespace App\Domain\Member;

use App\Notifications\MemberEmailCode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Kode 6 digit lewat email untuk aplikasi mobile (docs/mobile/KONTRAK-API.md §4.4.4): pendaftaran (keputusan M-05), reset
 * password (M-06), dan verifikasi email.
 *
 * - Kode berlaku 30 menit dengan paling banyak 5 percobaan; percobaan salah kelima menghabiskan kode.
 * - Kode baru untuk tujuan dan email yang sama paling cepat 60 detik setelah kode sebelumnya, dan kode lama tidak berlaku
 *   lagi begitu kode baru dibuat.
 * - Kode disimpan sebagai HMAC dengan APP_KEY, jadi isi database saja tidak cukup untuk mengetahuinya, dan tidak pernah
 *   dicatat di log. Emailnya dikirim lewat antrean dengan muatan terenkripsi (MemberEmailCode).
 * - Email yang tidak boleh menerima kode (tidak terdaftar, sudah terverifikasi, atau milik akun yang dihapus) mendapat baris
 *   pengganti yang tidak dikirim dan tidak bisa dibuktikan. Dengan begitu jawaban, langkah verifikasi, dan jeda kirim ulang
 *   sama untuk semua email, sehingga tidak bisa dipakai menebak email member.
 */
final class MemberAuthCodes
{
    public const int TTL_MINUTES = 30;

    public const int MAX_ATTEMPTS = 5;

    public const int RESEND_SECONDS = 60;

    /** Kirim ulang kode pendaftaran memakai pendaftaran terakhir dalam batas ini. */
    public const int REGISTRATION_HOURS = 24;

    /**
     * Waktu kode baru untuk tujuan dan email ini boleh diminta, atau null bila sekarang sudah boleh.
     */
    public function availableAt(AuthCodePurpose $purpose, string $email): ?CarbonImmutable
    {
        $last = MemberAuthCode::query()
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->orderByDesc('id')
            ->first(['id', 'created_at']);

        if ($last === null) {
            return null;
        }

        $at = CarbonImmutable::instance($last->created_at)->addSeconds(self::RESEND_SECONDS);

        return $at->isFuture() ? $at : null;
    }

    /**
     * Membuat kode dan mengirimnya ke email member, dalam bahasa yang sedang dipakai.
     *
     * @param  array<string, mixed>|null  $payload  data yang berlaku bila kodenya dibuktikan; disimpan terenkripsi
     */
    public function send(AuthCodePurpose $purpose, Member $member, ?array $payload = null): MemberAuthCode
    {
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);

        $row = $this->store($purpose, (string) $member->email, $member->id, self::hash($code), $payload);

        $member->notify((new MemberEmailCode($purpose, $code, self::TTL_MINUTES))->locale(app()->getLocale()));

        return $row;
    }

    /**
     * Baris pengganti untuk email yang tidak menerima kode. Hash-nya dari teks acak yang bukan 6 angka, jadi tidak ada
     * kode yang cocok dengannya.
     */
    public function decoy(AuthCodePurpose $purpose, string $email): MemberAuthCode
    {
        return $this->store($purpose, $email, null, self::hash(Str::random(40)), null);
    }

    /**
     * Memeriksa kode terbaru yang masih berlaku untuk tujuan dan email ini, lalu menandainya terpakai bila cocok. Kode yang
     * salah menambah hitungan percobaan, dan hitungan itu tetap tersimpan walaupun jawabannya galat.
     */
    public function consume(AuthCodePurpose $purpose, string $email, #[SensitiveParameter] string $code): MemberAuthCode|AuthCodeFailure
    {
        return DB::transaction(function () use ($purpose, $email, $code): MemberAuthCode|AuthCodeFailure {
            $row = $this->active($purpose, $email)->orderByDesc('id')->lockForUpdate()->first();

            if ($row === null) {
                return AuthCodeFailure::Expired;
            }

            if (! hash_equals($row->code_hash, self::hash($code))) {
                $row->attempts++;

                if ($row->attempts >= self::MAX_ATTEMPTS) {
                    $row->used_at = now();
                }

                $row->save();

                return $row->used_at === null ? AuthCodeFailure::Invalid : AuthCodeFailure::Expired;
            }

            $row->used_at = now();
            $row->save();

            return $row;
        });
    }

    /**
     * Pendaftaran terakhir email ini dalam 24 jam, untuk kirim ulang. Kodenya sendiri boleh sudah tidak berlaku.
     */
    public function latestRegistration(string $email): ?MemberAuthCode
    {
        return MemberAuthCode::query()
            ->where('email', $email)
            ->where('purpose', AuthCodePurpose::Register)
            ->where('created_at', '>=', now()->subHours(self::REGISTRATION_HOURS))
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Member penerima kode yang sudah dibuktikan, selama akunnya masih ada dan emailnya belum berganti sejak kode dikirim.
     */
    public function owner(MemberAuthCode $code): ?Member
    {
        if ($code->member_id === null) {
            return null;
        }

        return Member::query()->whereKey($code->member_id)->where('email', $code->email)->first();
    }

    /**
     * Waktu kode baru boleh diminta setelah kode ini.
     */
    public static function resendAvailableAt(MemberAuthCode $code): CarbonImmutable
    {
        return CarbonImmutable::instance($code->created_at)->addSeconds(self::RESEND_SECONDS);
    }

    /**
     * @param  array<string, mixed>|null  $payload
     */
    private function store(AuthCodePurpose $purpose, string $email, ?int $memberId, string $hash, ?array $payload): MemberAuthCode
    {
        return DB::transaction(function () use ($purpose, $email, $memberId, $hash, $payload): MemberAuthCode {
            // Kode lama dengan tujuan dan email yang sama tidak berlaku lagi.
            $this->active($purpose, $email)->update(['used_at' => now()]);

            return MemberAuthCode::query()->create([
                'purpose' => $purpose,
                'email' => $email,
                'member_id' => $memberId,
                'code_hash' => $hash,
                'payload' => $payload,
                'attempts' => 0,
                'expires_at' => now()->addMinutes(self::TTL_MINUTES),
                'used_at' => null,
            ]);
        });
    }

    /**
     * @return Builder<MemberAuthCode>
     */
    private function active(AuthCodePurpose $purpose, string $email): Builder
    {
        return MemberAuthCode::query()
            ->where('email', $email)
            ->where('purpose', $purpose)
            ->whereNull('used_at')
            ->where('expires_at', '>', now());
    }

    /**
     * HMAC dengan APP_KEY, sehingga kode 6 digit tidak bisa dicocokkan ulang dari isi database saja.
     */
    private static function hash(#[SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}
