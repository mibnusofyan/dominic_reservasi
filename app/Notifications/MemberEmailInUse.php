<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email untuk pemilik akun yang alamatnya dimasukkan sebagai email baru di profil member lain.
 *
 * Seperti halaman pendaftaran, form ganti email memberi jawaban yang sama untuk alamat baru dan alamat yang sudah
 * terdaftar, supaya tidak bisa dipakai menebak email member. Alamat yang sudah terdaftar tidak menerima tautan
 * konfirmasi, tetapi email ini.
 */
final class MemberEmailInUse extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $loginUrl,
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
            ->subject(__('site.profile.in_use_mail.subject'))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.profile.in_use_mail.intro', ['app' => config('app.name')]))
            ->action(__('site.profile.in_use_mail.action'), $this->loginUrl)
            ->line(__('site.profile.in_use_mail.ignore'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
