<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Dikirim ke alamat email lama setelah email akun diganti, supaya pemiliknya tahu bila bukan dia yang menggantinya.
 */
final class MemberEmailChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $newEmail) {}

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
            ->subject(__('site.profile.changed_mail.subject'))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.profile.changed_mail.intro', ['app' => config('app.name'), 'email' => $this->newEmail]))
            ->line(__('site.profile.changed_mail.warning'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
