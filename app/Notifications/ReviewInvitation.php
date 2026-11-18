<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Booking\Booking;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Undangan ulasan ke tamu sehari setelah tanggal check-out (matriks fitur D-07), dengan tautan ke formulir ulasan.
 */
final class ReviewInvitation extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly Booking $booking, public readonly string $url) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $booking = $this->booking;

        return (new MailMessage)
            ->subject(__('site.booking_mail.review.subject', ['hotel' => $booking->hotel->name]))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.booking_mail.review.intro', ['hotel' => $booking->hotel->name]))
            ->line(__('site.booking_mail.code', ['code' => $booking->code]))
            ->line(__('site.booking_mail.check_in', ['date' => $booking->check_in_date->translatedFormat('l, j F Y')]))
            ->line(__('site.booking_mail.check_out', ['date' => $booking->check_out_date->translatedFormat('l, j F Y')]))
            ->action(__('site.booking_mail.review.action'), $this->url)
            ->line(__('site.booking_mail.review.moderation'))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
