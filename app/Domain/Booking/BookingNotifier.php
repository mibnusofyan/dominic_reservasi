<?php

declare(strict_types=1);

namespace App\Domain\Booking;

use App\Domain\Inventory\Stay;
use App\Notifications\BookingConfirmed;
use App\Notifications\BookingExpired;
use App\Notifications\BookingPaidForHotel;
use App\Notifications\BookingPlaced;
use App\Support\StaySearch;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * Email booking lewat antrean (RENCANA-REWRITE.md Fase 5): ke tamu saat booking dibuat, lunas, dan kedaluwarsa; ke hotel
 * saat lunas. Email ke tamu memakai bahasa saat memesan. Tautannya mengarah ke situs hotel booking itu, karena email
 * lunas dan kedaluwarsa dikirim dari proses yang tidak tahu situs mana yang sedang dibuka.
 */
final class BookingNotifier
{
    public function placed(Booking $booking): void
    {
        $booking->loadMissing(['member', 'hotel.domains', 'rooms']);

        $booking->member->notify((new BookingPlaced($booking, $this->statusUrl($booking)))->locale($this->locale($booking)));
    }

    /**
     * Tamu menerima konfirmasi dengan tautan invoice; staf hotel menerima rincian booking. Setiap alamat staf mendapat
     * emailnya sendiri, supaya satu alamat yang ditolak server email tidak menggagalkan pengiriman ke alamat lain.
     */
    public function paid(Booking $booking): void
    {
        $booking->loadMissing(['member', 'hotel.domains', 'rooms']);

        $booking->member->notify(
            (new BookingConfirmed($booking, $this->statusUrl($booking), $this->invoiceUrl($booking)))->locale($this->locale($booking)),
        );

        foreach ($booking->hotel->reservationRecipients() as $address) {
            Notification::route('mail', $address)->notify((new BookingPaidForHotel($booking))->locale('id'));
        }
    }

    public function expired(Booking $booking): void
    {
        $booking->loadMissing(['member', 'hotel.domains', 'rooms']);
        $stay = new Stay(
            $booking->check_in_date->toImmutable(),
            max(1, (int) $booking->check_in_date->diffInDays($booking->check_out_date)),
            max(1, (int) $booking->rooms->sum('quantity')),
            max(1, $booking->guest_count),
        );

        $booking->member->notify(
            (new BookingExpired($booking, $this->hotelUrl($booking).route('rooms.index', StaySearch::query($stay), false)))->locale($this->locale($booking)),
        );
    }

    /**
     * Invoice PDF lewat tautan bertanda tangan, tanpa perlu masuk. Tanda tangannya atas path saja, jadi tetap berlaku
     * di domain hotel mana pun alamat itu dibuka.
     */
    public function invoiceUrl(Booking $booking): string
    {
        return $this->hotelUrl($booking).URL::signedRoute('invoices.show', ['code' => $booking->code], absolute: false);
    }

    private function statusUrl(Booking $booking): string
    {
        return $this->hotelUrl($booking).route('bookings.show', ['code' => $booking->code], false);
    }

    private function hotelUrl(Booking $booking): string
    {
        $booking->loadMissing('hotel.domains');

        return rtrim($booking->hotel->url() ?? (string) config('app.url'), '/');
    }

    private function locale(Booking $booking): string
    {
        return $booking->locale ?? (string) config('app.locale');
    }
}
