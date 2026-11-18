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
 * Email ke tamu setelah booking dibuat: rincian, tautan bayar, dan batas bayarnya.
 */
final class BookingPlaced extends Notification implements ShouldQueue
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
        $message = (new MailMessage)
            ->subject(__('site.booking_mail.placed.subject', ['code' => $this->booking->code]))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.booking_mail.placed.intro', ['hotel' => $this->booking->hotel->name]));

        return BookingDetails::append($message, $this->booking)
            ->action(__('site.booking_mail.placed.action'), $this->url)
            ->line(__('site.booking_mail.placed.deadline', ['time' => $this->booking->expires_at?->translatedFormat('j F Y, H:i') ?? '']))
            ->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
