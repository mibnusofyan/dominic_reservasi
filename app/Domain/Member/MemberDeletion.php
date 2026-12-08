<?php

declare(strict_types=1);

namespace App\Domain\Member;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Notifications\MemberAccountDeleted;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Menghapus akun member atas permintaannya sendiri (keputusan M-11; docs/mobile/KONTRAK-API.md §7), dari aplikasi
 * (DELETE /me) atau dari halaman web /mobile/delete-account.
 *
 * Booking dan ulasan merujuk member dengan kunci asing yang menolak penghapusan, jadi barisnya tetap ada sebagai kerangka
 * yang dihapus lunak. Semua data pribadi di baris itu dikosongkan, dan tautan Google, token aplikasi, serta kode email
 * dihapus, sehingga akun tidak bisa dipulihkan. Kebijakan Google Play tidak menghitung akun yang hanya dinonaktifkan sebagai
 * akun yang dihapus.
 *
 * Atas keputusan hotel, booking dan pembayarannya disimpan utuh sebagai catatan transaksi, termasuk salinan nama, email, dan
 * telepon tamu di booking. Ulasan tetap tampil dengan nama "Tamu" (Member::publicName). Karena email dikosongkan dan tautan
 * Google dihapus, email itu bisa dipakai lagi untuk mendaftar atau masuk lewat Google sebagai akun baru tanpa riwayat.
 *
 * Akun belum bisa dihapus selama ada booking aktif: menunggu pembayaran sebelum batas bayar, atau lunas dan tanggal
 * check-out-nya belum lewat. Selama itu tamu masih membutuhkan email konfirmasi, invoice, dan kabar pembatalan dari hotel.
 */
final class MemberDeletion
{
    /**
     * Kode booking aktif member, urut tanggal check-in. Sama dengan status awaiting_payment dan paid di API mobile.
     *
     * @return list<string>
     */
    public function activeBookings(Member $member): array
    {
        /** @var list<string> $codes */
        $codes = Booking::query()
            ->where('member_id', $member->id)
            ->where(function (Builder $active): void {
                $active
                    ->where(fn (Builder $pending): Builder => $pending
                        ->where('status', BookingStatus::Pending)
                        ->where('expires_at', '>', now()))
                    ->orWhere(fn (Builder $paid): Builder => $paid
                        ->where('status', BookingStatus::Paid)
                        ->where('check_out_date', '>=', today()->toDateString()));
            })
            ->orderBy('check_in_date')
            ->orderBy('id')
            ->pluck('code')
            ->all();

        return $codes;
    }

    /**
     * Menghapus akun, kecuali ada booking aktif. Setelah berhasil, alamat email lama menerima pemberitahuan dalam bahasa yang
     * sedang dipakai, supaya pemiliknya tahu bila bukan dia yang menghapus.
     *
     * @return list<string> kode booking aktif yang menahan penghapusan; kosong berarti akun sudah dihapus
     */
    public function delete(Member $member): array
    {
        $email = null;

        $blocking = DB::transaction(function () use ($member, &$email): array {
            // Dikunci, supaya dua permintaan hapus yang bersamaan tidak sama-sama mengirim pemberitahuan.
            $locked = Member::query()->whereKey($member->id)->lockForUpdate()->first();

            if ($locked === null) {
                return [];
            }

            $blocking = $this->activeBookings($locked);

            if ($blocking === []) {
                $email = $locked->email;
                $this->erase($locked);
            }

            return $blocking;
        });

        if (is_string($email) && filter_var($email, FILTER_VALIDATE_EMAIL) !== false) {
            Notification::route('mail', $email)->notify((new MemberAccountDeleted)->locale(app()->getLocale()));
        }

        return $blocking;
    }

    private function erase(Member $member): void
    {
        $email = $member->email;

        $member->socialAccounts()->delete();
        $member->tokens()->delete();

        MemberAuthCode::query()
            ->where('member_id', $member->id)
            ->when($email !== null, fn (Builder $codes): Builder => $codes->orWhere('email', $email))
            ->delete();

        if ($email !== null) {
            // Tautan atur password situs (broker "members"), disimpan per email.
            DB::table('member_password_reset_tokens')->where('email', $email)->delete();
        }

        // Jawaban POST /bookings yang disimpan untuk Idempotency-Key API mobile. Biasanya dibersihkan setelah 24 jam.
        DB::table('api_idempotency_keys')->where('member_id', $member->id)->delete();

        $member->forceFill([
            'email' => null,
            'password' => null,
            'legacy_password' => null,
            'first_name' => null,
            'last_name' => null,
            'phone' => null,
            'country_id' => null,
            'avatar_url' => null,
            'accepts_marketing' => false,
            'email_verified_at' => null,
            'remember_token' => null,
        ])->save();

        $member->delete();
    }
}
