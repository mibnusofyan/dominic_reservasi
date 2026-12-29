<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Domain\WhatsApp\WhatsAppMessage;
use App\Support\PhoneNumber;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Config;

final class WhatsAppWebhookController
{
    /**
     * Selisih jam yang diterima antara Meta dan server ini, dalam detik. Waktu pesan dari Meta bisa sedikit lebih maju
     * dari jam server yang tertinggal; pesan seperti itu tetap diproses, sedangkan waktu yang jauh di depan diabaikan.
     */
    private const int CLOCK_SKEW_SECONDS = 300;

    /** Jenis pesan media/lampiran non-teks yang dibalas singkat tanpa mengunduh isi atau memanggil Gemini (U08). */
    private const array MEDIA_TYPES = ['image', 'video', 'audio', 'document', 'sticker', 'location', 'contacts'];

    public function verify(Request $request): Response
    {
        abort_unless(Config::boolean('whatsapp.enabled'), 404);
        // PHP mengubah titik pada query string Meta (hub.mode, dst.) menjadi garis bawah.
        $query = $request->query();
        $token = Config::string('whatsapp.verify_token');
        $given = $query['hub_verify_token'] ?? null;
        $challenge = $query['hub_challenge'] ?? null;
        abort_unless(($query['hub_mode'] ?? null) === 'subscribe' && $token !== '' && is_string($given)
            && hash_equals($token, $given) && is_string($challenge) && $challenge !== '', 403);

        return response($challenge, 200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
    }

    public function receive(Request $request): Response
    {
        abort_unless(Config::boolean('whatsapp.enabled'), 404);
        $secret = Config::string('whatsapp.app_secret');
        $phoneId = Config::string('whatsapp.phone_number_id');
        abort_if($secret === '' || $phoneId === '', 503);
        $signature = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
        abort_unless(hash_equals($signature, (string) $request->header('X-Hub-Signature-256')), 403);

        $payload = $request->json()->all();
        if (($payload['object'] ?? null) !== 'whatsapp_business_account') {
            return response()->noContent(200);
        }

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = $change['value'] ?? null;
                if (($change['field'] ?? null) !== 'messages' || ! is_array($value)
                    || data_get($value, 'metadata.phone_number_id') !== $phoneId) {
                    continue;
                }
                foreach ((array) ($value['statuses'] ?? []) as $status) {
                    if (is_array($status)) {
                        WhatsAppMessage::recordStatus($phoneId, $status);
                    }
                }
                $messages = $value['messages'] ?? [];
                if (is_array($messages) && $messages !== [] && WhatsAppMessage::hotelActive()) {
                    // Nomor tampilan bot dipakai untuk mencegah tautan admin yang mengarah kembali ke bot.
                    $display = data_get($value, 'metadata.display_phone_number');
                    $display = is_string($display) ? PhoneNumber::international($display) : null;
                    $businessPhone = $display !== null && strlen($display) <= 20 ? $display : null;
                    foreach ($messages as $message) {
                        if (is_array($message)) {
                            $this->enqueueMessage($phoneId, $message, $businessPhone);
                        }
                    }
                }
            }
        }

        return response()->noContent(200);
    }

    /** @param array<string, mixed> $message */
    private function enqueueMessage(string $phoneId, array $message, ?string $businessPhone): void
    {
        $id = $message['id'] ?? null;
        $sender = $message['from'] ?? null;
        if (! is_string($sender) || ! preg_match('/^[0-9]{5,20}$/D', $sender)) {
            $sender = $message['from_user_id'] ?? null;
            if (! is_string($sender) || ! preg_match('/^[A-Z]{2}\.[a-zA-Z0-9]{1,128}$/D', $sender)) {
                return;
            }
        }
        $now = now()->getTimestamp();
        $timestamp = filter_var($message['timestamp'] ?? null, FILTER_VALIDATE_INT);
        $type = $message['type'] ?? null;
        if (isset($message['group_id']) || ! is_string($type)
            || ! is_string($id) || ! preg_match('/^[!-~]{1,255}$/D', $id)
            || $timestamp === false || $timestamp <= 0 || $timestamp > $now + self::CLOCK_SKEW_SECONDS) {
            return;
        }
        if ($type === 'text') {
            $body = data_get($message, 'text.body');
            if (! is_string($body)) {
                return;
            }
            // Waktu yang lebih maju dicatat sebagai waktu terima server, supaya jendela 24 jam tidak melewati batas Meta.
            WhatsAppMessage::enqueue($phoneId, $id, $sender, min($timestamp, $now), $body, $businessPhone);

            return;
        }
        if (in_array($type, self::MEDIA_TYPES, true)) {
            // Media dan caption tidak disimpan atau diunduh; tamu tetap mendapat balasan singkat agar tidak dibiarkan diam.
            WhatsAppMessage::enqueue($phoneId, $id, $sender, min($timestamp, $now), null, $businessPhone, $type);
        }
    }
}
