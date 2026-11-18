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
 * Email ke tamu saat staf hotel membatalkan booking (matriks fitur E-28). Alasan pembatalan tidak disebut, karena
 * catatan itu untuk staf.
 */
final class BookingCancelled extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly Booking $booking, public readonly string $bookingUrl) {}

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
        $hotel = $booking->hotel;

        $message = (new MailMessage)
            ->subject(__('site.booking_mail.cancelled.subject', ['code' => $booking->code]))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.booking_mail.cancelled.intro', ['hotel' => $hotel->name]));

        BookingDetails::append($message, $booking);

        if ($booking->paid_at !== null) {
            $message->line(__('site.booking_mail.cancelled.refund'));
        }

        $contact = implode(', ', array_filter([$hotel->phone, $hotel->email]));

        $message->action(__('site.booking_mail.cancelled.action'), $this->bookingUrl);

        if ($contact !== '') {
            $message->line(__('site.booking_mail.cancelled.contact', ['contact' => $contact]));
        }

        return $message->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
