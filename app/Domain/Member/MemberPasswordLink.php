<?php

declare(strict_types=1);

namespace App\Domain\Member;

use App\Domain\Hotel\Hotel;
use App\Notifications\MemberAccountCreated;
use App\Notifications\MemberResetPassword;
use Closure;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Tautan pengaturan password yang dikirim staf kepada member (matriks fitur E-20). Staf tidak pernah menetapkan atau
 * mengetahui password member: tautannya dikirim ke email member, dan member sendiri yang membuat passwordnya.
 *
 * Tautan dibuat lewat broker reset password bawaan framework (TL-15), dengan masa berlaku dan jeda kirim ulang yang
 * sama dengan halaman lupa password. Alamatnya mengarah ke situs hotel aktif staf, bukan ke host panel admin. Bahasa
 * email mengikuti bahasa booking terakhir member, karena bahasa pilihan member tidak diketahui dari panel admin.
 */
final readonly class MemberPasswordLink
{
    /**
     * Tautan untuk mengatur password baru bagi member yang sudah ada, misalnya yang lupa password atau selama ini hanya
     * masuk lewat Google.
     *
     * @return string Password::RESET_LINK_SENT; Password::RESET_THROTTLED bila tautan untuk member ini baru saja
     *                dikirim; Password::INVALID_USER bila member tidak punya email
     */
    public function reset(Member $member, Hotel $hotel): string
    {
        return $this->send($member, $hotel, static fn (string $url): Notification => new MemberResetPassword($url));
    }

    /**
     * Email selamat datang bagi member yang baru ditambahkan staf, dengan tautan untuk membuat password pertamanya.
     *
     * @return string status broker seperti reset()
     */
    public function welcome(Member $member, Hotel $hotel): string
    {
        return $this->send($member, $hotel, static fn (string $url): Notification => new MemberAccountCreated($url, $hotel->name, $member->displayName()));
    }

    /**
     * @param  Closure(string): Notification  $notification
     */
    private function send(Member $member, Hotel $hotel, Closure $notification): string
    {
        // Tanpa email, broker akan mencari member yang emailnya kosong.
        if ($member->email === null) {
            return Password::INVALID_USER;
        }

        $hotel->loadMissing('domains');
        $site = rtrim($hotel->url() ?? (string) config('app.url'), '/');
        $locale = $this->locale($member);

        return Password::broker('members')->sendResetLink(
            ['email' => $member->email],
            static function (Member $user, string $token) use ($site, $locale, $notification): void {
                $url = $site.route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false);

                $user->notify($notification($url)->locale($locale));
            },
        );
    }

    private function locale(Member $member): string
    {
        $locale = $member->bookings()->whereNotNull('locale')->latest('id')->value('locale');

        return is_string($locale) && array_key_exists($locale, (array) config('site.locales')) ? $locale : (string) config('app.locale');
    }
}
