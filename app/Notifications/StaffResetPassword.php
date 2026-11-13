<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Email berisi tautan untuk mengatur password staf. Dikirim lewat antrean,
 * supaya halaman tidak menunggu server email.
 */
final class StaffResetPassword extends ResetPassword implements ShouldQueue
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
            ->subject('Atur password Panel Admin')
            ->greeting('Halo,')
            ->line('Kami menerima permintaan untuk mengatur password akun staf Anda di Panel Admin.')
            ->action('Atur password', $url)
            ->line("Tautan ini berlaku selama {$minutes} menit dan hanya bisa dipakai satu kali.")
            ->line('Bila Anda tidak memintanya, abaikan email ini. Password Anda tidak berubah.')
            ->salutation('Salam, '.config('app.name'));
    }
}
