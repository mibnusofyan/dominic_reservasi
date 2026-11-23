<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Email untuk staf yang akunnya baru dibuat super admin (matriks fitur E-21): tautan untuk membuat password pertamanya
 * di panel admin. Super admin tidak pernah menetapkan atau mengetahui password staf. Tautannya token reset password
 * staf, jadi masa berlakunya sama; sesudah itu staf meminta tautan baru lewat "Lupa password?".
 */
final class StaffAccountCreated extends ResetPassword implements ShouldQueue
{
    use Queueable;

    /**
     * @param  mixed  $notifiable
     */
    protected function resetUrl($notifiable): string
    {
        return route('admin.password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ]);
    }

    /**
     * @param  string  $url
     */
    protected function buildMailMessage($url): MailMessage
    {
        $minutes = (int) config('auth.passwords.staff.expire');

        return (new MailMessage)
            ->subject('Akun Panel Admin Anda sudah dibuat')
            ->greeting('Halo,')
            ->line('Super admin membuat akun staf untuk Anda di Panel Admin '.config('app.name').'. Buat password Anda lewat tombol di bawah.')
            ->action('Buat password', $url)
            ->line("Tautan ini berlaku selama {$minutes} menit dan hanya bisa dipakai satu kali.")
            ->line('Bila tautannya sudah tidak berlaku, buka halaman masuk Panel Admin, pilih "Lupa password?", lalu masukkan email ini.')
            ->line('Bila Anda tidak merasa memiliki akun ini, abaikan email ini.')
            ->salutation('Salam, '.config('app.name'));
    }
}
