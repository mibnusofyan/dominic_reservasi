<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email untuk member yang ditambahkan staf hotel di panel admin (matriks fitur E-20): tautan untuk membuat password
 * pertamanya. Staf tidak pernah menetapkan atau mengetahui password member. Tautannya memakai token reset password
 * bawaan framework, jadi masa berlakunya sama; bila sudah lewat, member meminta tautan baru lewat "Lupa password?".
 */
final class MemberAccountCreated extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $url,
        public readonly string $hotelName,
        public readonly string $memberName,
    ) {}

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
            ->subject(__('site.member_created.mail.subject', ['hotel' => $this->hotelName]))
            ->greeting(__('site.member_created.mail.greeting', ['name' => $this->memberName]))
            ->line(__('site.member_created.mail.intro', ['hotel' => $this->hotelName]))
            ->action(__('site.member_created.mail.action'), $this->url)
            ->line(__('site.password_reset.mail.expiry', ['minutes' => $minutes]))
            ->line(__('site.member_created.mail.renew'))
            ->line(__('site.member_created.mail.ignore'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
