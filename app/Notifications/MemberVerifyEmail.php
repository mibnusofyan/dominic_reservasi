<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email berisi tautan verifikasi alamat email member baru. Dikirim lewat antrean; alamat tautan dan bahasanya
 * ditentukan saat member mendaftar (Member::sendEmailVerificationNotification).
 */
final class MemberVerifyEmail extends Notification implements ShouldQueue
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
        $minutes = (int) config('auth.verification.expire', 60);

        return (new MailMessage)
            ->subject(__('site.verify.mail.subject'))
            ->greeting(__('site.verify.mail.greeting'))
            ->line(__('site.verify.mail.intro', ['app' => config('app.name')]))
            ->action(__('site.verify.mail.action'), $this->url)
            ->line(__('site.verify.mail.expiry', ['minutes' => $minutes]))
            ->line(__('site.verify.mail.ignore'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
