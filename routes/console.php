<?php

declare(strict_types=1);

use App\Domain\Member\MemberAuthCode;
use App\Domain\Payment\PaymentLog;
use App\Http\Api\Mobile\Support\IdempotencyKey;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Booking yang lewat batas bayar menjadi kedaluwarsa, sehingga stoknya kembali (matriks fitur C-16).
// Di server, penjadwal dijalankan cron setiap menit: php artisan schedule:run.
Schedule::command('bookings:expire')->everyMinute()->withoutOverlapping();

// Tagihan Doku yang masih menunggu ditanyakan statusnya, untuk pembayaran yang notifikasinya tidak sampai.
Schedule::command('payments:reconcile')->everyFiveMinutes()->withoutOverlapping();

// Catatan komunikasi dengan penyedia pembayaran yang lewat masa simpannya (config/payment.php) dihapus setiap malam,
// bersama kode email API mobile yang lebih tua dari dua hari (MemberAuthCode::prunable) dan kunci idempotensi pemesanan
// yang lebih tua dari sehari (IdempotencyKey::prunable).
Schedule::command('model:prune', ['--model' => [PaymentLog::class, MemberAuthCode::class, IdempotencyKey::class]])->dailyAt('03:00')->withoutOverlapping();

// Undangan ulasan sehari setelah tanggal check-out (matriks fitur D-07), dikirim pagi hari waktu hotel.
Schedule::command('reviews:invite')->dailyAt('10:00')->withoutOverlapping();

// Folder gambar yang tidak lagi punya baris media dihapus setiap malam. Folder seperti itu muncul bila staf mengganti
// atau menghapus gambar saat ukuran turunannya masih dibuat antrean: pekerja antrean menulis berkasnya setelah
// foldernya terhapus. Disk media (public) hanya berisi folder media, jadi tidak ada berkas lain yang ikut terhapus.
Schedule::command('media-library:clean --force')->dailyAt('03:30')->withoutOverlapping();

// Token aplikasi mobile yang sudah sehari kedaluwarsa dihapus setiap malam.
Schedule::command('sanctum:prune-expired', ['--hours' => 24])->dailyAt('03:40')->withoutOverlapping();

// Isi percakapan, nomor tujuan, teks balasan, jejak Gemini, dan kunci deduplikasi WhatsApp yang melewati masa simpan
// (config/whatsapp.php) dibersihkan setiap malam; kunci deduplikasi selalu dijaga minimal 7 hari.
Schedule::command('whatsapp:prune')->dailyAt('03:50')->withoutOverlapping();
