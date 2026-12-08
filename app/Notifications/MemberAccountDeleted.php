<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Dikirim ke alamat email akun yang baru saja dihapus (App\Domain\Member\MemberDeletion), supaya pemiliknya tahu bila bukan
 * dia yang menghapusnya. Lewat antrean dengan muatan terenkripsi, karena alamatnya tidak lagi tersimpan di data member.
 */
final class MemberAccountDeleted extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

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
            ->subject(__('mobile.deleted_mail.subject'))
            ->greeting(__('mobile.code_mail.greeting'))
            ->line(__('mobile.deleted_mail.intro', ['app' => config('app.name')]))
            ->line(__('mobile.deleted_mail.kept'))
            ->line(__('mobile.deleted_mail.again'))
            ->line(__('mobile.deleted_mail.warning'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
