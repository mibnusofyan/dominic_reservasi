<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Booking\Booking;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\SerializesModels;

/**
 * Email ke alamat reservasi hotel saat sebuah booking lunas, selalu dalam bahasa Indonesia, berisi data yang diperlukan
 * staf untuk menyiapkan kedatangan tamu.
 */
final class BookingPaidForHotel extends Notification implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public readonly Booking $booking) {}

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
        $nights = (int) $booking->check_in_date->diffInDays($booking->check_out_date);

        $message = (new MailMessage)
            ->subject(__('site.booking_mail.for_hotel.subject', ['code' => $booking->code, 'guest' => $booking->guest_name]))
            ->greeting(__('site.password_reset.mail.greeting'))
            ->line(__('site.booking_mail.for_hotel.intro'))
            ->line(__('site.booking_mail.for_hotel.guest', ['name' => $booking->guest_name]))
            ->line(__('site.booking_mail.for_hotel.contact', ['email' => $booking->guest_email ?? '-', 'phone' => $booking->guest_phone ?? '-']));

        BookingDetails::append($message, $booking)
            ->line(__('site.booking_mail.for_hotel.nights', ['count' => $nights]));

        if ($booking->extrabed_quantity > 0) {
            $message->line(__('site.booking_mail.for_hotel.extrabeds', ['count' => $booking->extrabed_quantity]));
        }

        if ($booking->pickup_point !== null) {
            $message->line(__('site.booking_mail.for_hotel.pickup', ['point' => __('site.checkout.pickup_points.'.$booking->pickup_point->value)]));
        }

        if ($booking->discount_total > 0) {
            $message->line(__('site.booking_mail.for_hotel.discount', ['amount' => Money::rupiah($booking->discount_total)]));
        }

        if ($booking->special_request !== null && $booking->special_request !== '') {
            $message->line(__('site.booking_mail.for_hotel.special_request', ['text' => $booking->special_request]));
        }

        return $message->salutation(__('site.password_reset.mail.salutation', ['app' => config('app.name')]));
    }
}
