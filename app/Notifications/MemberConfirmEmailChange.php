<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Dikirim ke alamat email baru saat member meminta penggantian email (matriks fitur B-07). Email baru baru
 * dipakai setelah tautan ini dibuka.
 */
final class MemberConfirmEmailChange extends Notification implements ShouldQueue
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
        return (new MailMessage)
            ->subject(__('site.profile.confirm_mail.subject'))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.profile.confirm_mail.intro', ['app' => config('app.name')]))
            ->action(__('site.profile.confirm_mail.action'), $this->url)
            ->line(__('site.verify.mail.expiry', ['minutes' => (int) config('auth.verification.expire', 60)]))
            ->line(__('site.profile.confirm_mail.ignore'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
