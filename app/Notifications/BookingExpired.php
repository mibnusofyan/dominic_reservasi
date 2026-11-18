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
 * Email ke tamu saat booking dibatalkan karena batas bayarnya lewat, dengan tautan untuk mencari kamar lagi.
 */
final class BookingExpired extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly Booking $booking, public readonly string $searchUrl) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject(__('site.booking_mail.expired.subject', ['code' => $this->booking->code]))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.booking_mail.expired.intro', ['hotel' => $this->booking->hotel->name]));

        return BookingDetails::append($message, $this->booking)
            ->action(__('site.booking_mail.expired.action'), $this->searchUrl)
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
