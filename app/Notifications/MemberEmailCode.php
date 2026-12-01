<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Member\AuthCodePurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use SensitiveParameter;

/**
 * Email berisi kode 6 digit dari aplikasi mobile: pendaftaran, reset password, atau verifikasi email (MemberAuthCodes).
 * Dikirim lewat antrean dengan muatan terenkripsi, karena kodenya ikut tersimpan di tabel antrean sampai terkirim. Bahasanya
 * ditentukan saat kode dibuat, dari bahasa permintaan aplikasi.
 */
final class MemberEmailCode extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly AuthCodePurpose $purpose,
        #[SensitiveParameter] public readonly string $code,
        public readonly int $minutes,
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
        $key = 'mobile.code_mail.'.$this->purpose->value;

        return (new MailMessage)
            ->subject(__($key.'.subject'))
            ->greeting(__('mobile.code_mail.greeting'))
            ->line(__($key.'.intro', ['app' => config('app.name')]))
            ->line('**'.$this->code.'**')
            ->line(__('mobile.code_mail.expiry', ['minutes' => $this->minutes]))
            ->line(__($key.'.ignore'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
