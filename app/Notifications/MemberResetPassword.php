<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email berisi tautan untuk mengatur password member. Dikirim lewat antrean, supaya halaman tidak menunggu
 * server email.
 *
 * Alamat tautannya dibuat saat member meminta, bukan saat antrean berjalan, supaya mengarah ke situs yang
 * sedang dibuka member (situs grup atau salah satu situs hotel). Bahasa email mengikuti bahasa yang dipilih
 * member saat meminta (Member::sendPasswordResetNotification).
 */
final class MemberResetPassword extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.members.expire');

        return (new MailMessage)
            ->subject(__('site.password_reset.mail.subject'))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.password_reset.mail.intro'))
            ->action(__('site.password_reset.mail.action'), $this->url)
            ->line(__('site.password_reset.mail.expiry', ['minutes' => $minutes]))
            ->line(__('site.password_reset.mail.ignore'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
