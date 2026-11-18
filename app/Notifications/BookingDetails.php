<?php

declare(strict_types=1);

namespace App\Notifications;

use App\Domain\Booking\Booking;
use App\Support\Money;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Baris rincian booking yang sama di semua email booking, dalam bahasa email itu.
 */
final class BookingDetails
{
    public static function append(MailMessage $message, Booking $booking): MailMessage
    {
        $line = $booking->rooms->first();
        $lines = [
            __('site.booking_mail.code', ['code' => $booking->code]),
            __('site.booking_mail.hotel', ['hotel' => $booking->hotel->name]),
            $line !== null ? __('site.booking_mail.room', ['room' => $line->room_name, 'count' => $line->quantity]) : null,
            __('site.booking_mail.check_in', ['date' => $booking->check_in_date->translatedFormat('l, j F Y')]),
            __('site.booking_mail.check_out', ['date' => $booking->check_out_date->translatedFormat('l, j F Y')]),
            __('site.booking_mail.guests', ['guests' => trans_choice('site.search.guests_count', $booking->guest_count, ['count' => $booking->guest_count])]),
            __('site.booking_mail.total', ['amount' => Money::rupiah($booking->total + $booking->payment_fee)]),
        ];

        foreach (array_filter($lines) as $text) {
            $message->line($text);
        }

        return $message;
    }
}
