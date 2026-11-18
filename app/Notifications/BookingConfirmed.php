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
 * Email ke tamu setelah pembayaran diterima, dengan tautan invoice PDF dan halaman booking.
 */
final class BookingConfirmed extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly Booking $booking,
        public readonly string $bookingUrl,
        public readonly string $invoiceUrl,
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
        $message = (new MailMessage)
            ->subject(__('site.booking_mail.confirmed.subject', ['code' => $this->booking->code]))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.booking_mail.confirmed.intro', ['hotel' => $this->booking->hotel->name]));

        return BookingDetails::append($message, $this->booking)
            ->action(__('site.booking_mail.confirmed.action'), $this->invoiceUrl)
            ->line(__('site.booking_mail.confirmed.details', ['url' => $this->bookingUrl]))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
