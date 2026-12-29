<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Support\ChatbotInventory;

beforeEach(function (): void {
    ChatbotInventory::seed();
    Hotel::query()->whereKey(1)->update(['mobile_phone' => '0858 5877 8888']);
});

it('menjalankan percakapan berurutan tanpa menyimpan atau mengirim pesan', function (): void {
    Http::fake();
    // Fixture inventaris sudah memuat booking yang menahan jatah; simulator tidak boleh menambahnya.
    $bookings = DB::table('bookings')->count();

    $this->artisan('chatbot:chat', ['--date' => '2026-12-12 09:00', '--message' => ['3', '12-14 Desember', '2 kamar 4 orang', 'ya', '1']])
        ->expectsOutputToContain('Simulator chatbot Dominic, Sabtu, 12 Desember 2026 pukul 09.00 WIB.')
        ->expectsOutputToContain('Anda: 12-14 Desember')
        ->expectsOutputToContain('1. Deluxe Double — perkiraan subtotal kamar Rp1.500.000')
        ->expectsOutputToContain('https://wa.me/6285858778888?text=')
        ->assertSuccessful();

    $this->assertDatabaseCount('whatsapp_conversations', 0)->assertDatabaseCount('whatsapp_messages', 0)->assertDatabaseCount('bookings', $bookings);
    Http::assertNothingSent();
    // Waktu simulasi tidak terbawa keluar dari perintah.
    expect(Carbon::getTestNow())->toBeNull();
});

it('berjalan interaktif sampai penguji mengetik /keluar', function (): void {
    $this->artisan('chatbot:chat', ['--date' => '2026-12-12'])
        ->expectsQuestion('Anda', 'menu')
        ->expectsOutputToContain('4. Hubungi admin')
        ->expectsQuestion('Anda', '/reset')
        ->expectsOutputToContain('Percakapan dimulai ulang.')
        ->expectsQuestion('Anda', '/keluar')
        ->assertSuccessful();
});

it('menolak tanggal yang tidak dikenali dan hotel Dominic yang tidak aktif', function (): void {
    $this->artisan('chatbot:chat', ['--date' => 'bukan-tanggal', '--message' => ['menu']])->assertExitCode(2);
    Hotel::query()->whereKey(1)->update(['is_active' => false]);
    $this->artisan('chatbot:chat', ['--message' => ['menu']])
        ->expectsOutputToContain('tidak aktif atau belum ada')
        ->assertFailed();
});
