<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email untuk pemilik akun yang emailnya dipakai lagi di formulir pendaftaran.
 *
 * Halaman pendaftaran memberi jawaban yang sama untuk email baru dan email yang sudah terdaftar, supaya tidak
 * bisa dipakai menebak email member. Pemilik email yang sudah terdaftar menerima email ini, berisi tautan
 * masuk dan tautan lupa password.
 */
final class MemberAlreadyRegistered extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $loginUrl,
        public readonly string $resetUrl,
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
        return (new MailMessage)
            ->subject(__('site.register.existing_mail.subject'))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.register.existing_mail.intro', ['app' => config('app.name')]))
            ->action(__('site.register.existing_mail.action'), $this->loginUrl)
            ->line(__('site.register.existing_mail.reset', ['url' => $this->resetUrl]))
            ->line(__('site.register.existing_mail.ignore'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
