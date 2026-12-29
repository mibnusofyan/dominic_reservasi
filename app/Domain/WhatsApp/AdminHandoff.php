<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use App\Domain\Hotel\Hotel;
use App\Support\PhoneNumber;

/**
 * Sambungan ke admin hotel: tautan wa.me ke nomor WhatsApp publik hotel (`mobile_phone`) dengan draf ringkasan.
 *
 * Tamu membuka chat admin sendiri dan menekan Kirim; bot tidak mengirim apa pun ke admin. Bila nomor publik kosong
 * atau sama dengan nomor bot, balasan memakai telepon dan email publik hotel. Nomor dan email internal
 * (`staff_whatsapp_number`, `reservation_email`) tidak pernah dipakai.
 */
final class AdminHandoff
{
    /** Topik FAQ resmi tentang jam layanan resepsionis dan WhatsApp staf. */
    private const int HOURS_TOPIC = 23;

    public function __construct(private readonly GeminiTools $tools) {}

    /** Balasan untuk tamu: pengantar, tautan atau kontak cadangan, draf, dan jam layanan dari FAQ. */
    public function message(Hotel $hotel, ChatState $state, ?string $botPhone, ?string $intro = null): string
    {
        $draft = $this->draft($hotel, $state);
        $lines = $intro === null ? [] : [$intro];
        $url = $this->link($hotel, $botPhone);
        if ($url !== null) {
            $lines[] = "Silakan lanjutkan dengan admin {$hotel->name} melalui tautan berikut. Periksa draf pesannya, lalu tekan Kirim:";
            $lines[] = $url.'?text='.rawurlencode($draft);
        } else {
            $contacts = array_filter([
                filled($hotel->phone) ? 'telepon '.$hotel->phone : null,
                filled($hotel->email) ? 'email '.$hotel->email : null,
            ]);
            $lines[] = $contacts === []
                ? "Silakan hubungi resepsionis {$hotel->name} secara langsung dan sampaikan ringkasan berikut."
                : "Silakan hubungi admin {$hotel->name} melalui ".implode(' atau ', $contacts).' dan sampaikan ringkasan berikut.';
        }
        $lines[] = 'Ringkasan: '.$draft;
        $hours = $this->tools->topics()[self::HOURS_TOPIC]['answer'] ?? null;
        if ($hours !== null) {
            $lines[] = $hours;
        }

        return implode("\n", $lines);
    }

    /** Draf pesan ke admin, hanya dari isian yang sudah diketahui. */
    public function draft(Hotel $hotel, ChatState $state): string
    {
        $checkIn = $state->text('check_in');
        $checkOut = $state->text('check_out');
        $details = [];
        if ($checkIn !== null && $checkOut !== null) {
            $details[] = IndonesianDate::period($checkIn, $checkOut);
        } elseif ($checkIn !== null) {
            $details[] = 'check-in '.IndonesianDate::short($checkIn);
        }
        if (($rooms = $state->number('rooms')) !== null) {
            $details[] = $rooms.' kamar';
        }
        if (($guests = $state->number('guests')) !== null) {
            $details[] = $guests.' tamu';
        }
        if (($extraBeds = $state->number('extra_beds')) !== null && $extraBeds > 0) {
            $details[] = $extraBeds.' extra bed';
        }

        $text = "Halo Admin {$hotel->name}, saya ingin menanyakan reservasi".($details === [] ? '.' : ' untuk '.implode(', ', $details).'.');
        if (($choice = $state->text('choice_name')) !== null) {
            $text .= " Pilihan saya {$choice}.";
        }

        return $text.($checkIn !== null && $checkOut !== null ? ' Mohon cek kembali ketersediaan dan harga akhirnya.' : ' Mohon bantuannya.');
    }

    /** Tautan wa.me ke nomor publik hotel, atau null bila nomornya kosong atau sama dengan nomor bot. */
    public function link(Hotel $hotel, ?string $botPhone): ?string
    {
        $admin = PhoneNumber::international($hotel->mobile_phone);
        if ($admin === null || $admin === PhoneNumber::international($botPhone)) {
            return null;
        }

        return PhoneNumber::whatsappUrl($admin);
    }
}
