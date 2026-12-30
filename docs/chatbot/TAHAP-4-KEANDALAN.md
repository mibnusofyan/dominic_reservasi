# Tahap 4 — Keandalan, retensi dan urutan pengiriman

**Kriteria lulus.** Pengiriman ulang webhook tidak membuat balasan kedua, kegagalan jaringan dan worker ditangani secara aman tanpa risiko balasan ganda, pesan media mendapat jawaban singkat tanpa mengunduh isi atau memanggil Gemini, pembersihan data terjadwal menjaga kunci deduplikasi minimal 7 hari, dan urutan percakapan tetap terjaga saat beberapa worker aktif. [Rencana pengembangan](RENCANA-PENGEMBANGAN.md)

**Status 15 Desember 2026.** Seluruh celah Tahap 4 selesai ditutup dan lulus tes otomatis, termasuk uji konkurensi dua proses worker sungguhan pada MariaDB.

## 1. Kirim ulang aman vs status belum pasti (`uncertain`)

[SendWhatsAppReply](../../app/Domain/WhatsApp/SendWhatsAppReply.php) memisahkan kegagalan jaringan yang pasti terjadi sebelum request keluar dari kegagalan yang ambigu sesudah request dikirim ke Meta.

| Kondisi | Status akhir / sementara | Perilaku |
| --- | --- | --- |
| Galat pra-koneksi (cURL 5, 6 DNS gagal, 7 koneksi ditolak, 35/51/60 TLS handshake, cURL 28 *connection/resolving timed out*) | `pending` (`connect_error`), lalu `failed` bila 3 kali gagal | Diulang dengan jeda `30s`, `60s` (maksimal `MAX_SEND_ATTEMPTS = 3`). Memakai ulang `reply_text` tanpa menjalankan `ChatEngine` atau Gemini lagi. |
| HTTP `429` | `pending` (`http_429`), lalu `failed` bila 3 kali gagal | Diulang dengan jeda `30s`, `60s`, memakai ulang `reply_text`. |
| Timeout baca sesudah request keluar (cURL 28 *operation timed out*), balasan kosong (cURL 52), sambungan putus di tengah (cURL 56), atau galat jaringan tak dikenal | `uncertain` (`connection`) | Tidak dikirim ulang agar tamu tidak menerima balasan ganda. Status dapat bergerak maju bila webhook `sent`/`delivered`/`read` dari Meta tiba belakangan. |
| HTTP `5xx` atau respons `2xx` tanpa ID pesan | `uncertain` (`http_NNN`) | Tidak dikirim ulang. |
| HTTP `4xx` selain `429` | `failed` (`http_NNN`) | Tidak dikirim ulang. |
| Worker terhenti saat `state = sending` | `uncertain` (`worker_interrupted`) | Percobaan berikutnya menandai `uncertain` tanpa mengirim request kedua. |
| Worker mati saat job masih `pending` di antrean | Tetap `pending` di tabel `jobs` | Dipulihkan otomatis sesudah `retry_after` (90 detik) saat worker hidup kembali. |
| Saklar `WHATSAPP_ENABLED=false` atau lewat jendela 24 jam | `skipped` (`disabled` / `window_closed`) | `inbound_text` dihapus, tidak ada request ke Meta, dan pesan yang sudah dilewati tidak dikirim terlambat ketika saklar dinyalakan lagi. |

## 2. Balasan untuk pesan media (U08)

[WhatsAppWebhookController](../../app/Http/Controllers/WhatsAppWebhookController.php) kini menerima pesan media/lampiran (`image`, `video`, `audio`, `document`, `sticker`, `location`, `contacts`) yang memiliki pengirim, ID pesan, dan timestamp sah, lalu mengantrekannya dengan `message_type` sesuai jenisnya dan `inbound_text = null`.

- Media tidak diunduh, ID media dan caption (yang mungkin memuat data pribadi) tidak pernah disimpan dan tidak dikirim ke Gemini.
- [ChatEngine::unsupportedMedia()](../../app/Domain/WhatsApp/ChatEngine.php) membalas singkat bahwa bot saat ini hanya dapat membaca pesan teks, menyertakan arahan `*menu*` serta kontak/tautan admin (dengan perlindungan anti-tautan melingkar dan tanpa kontak internal).
- Tahap dan isian percakapan yang sedang berjalan tetap dipertahankan; `reply_action` dicatat sebagai `unsupported_media`.
- Event non-percakapan seperti `reaction` dan `system` tetap diabaikan agar tidak memicu balasan yang mengganggu.

## 3. Masa simpan data dan `whatsapp:prune`

Pembersihan terjadwal dijalankan oleh perintah [whatsapp:prune](../../app/Console/Commands/WhatsAppPrune.php) setiap malam pukul `03:50` WIB ([routes/console.php](../../routes/console.php)) dengan `withoutOverlapping()`. Opsi `--dry-run` menghitung jumlah baris tanpa mengubah database.

Nilai awal yang dipasang pada [config/whatsapp.php](../../config/whatsapp.php) dapat diubah melalui `.env`; angka masa simpan akhir tetap menjadi keputusan hotel sebelum pilot:

| Konfigurasi (`.env`) | Nilai awal | Batas minimum | Data yang dibersihkan |
| --- | --- | --- | --- |
| `WHATSAPP_CONTENT_RETENTION_DAYS` | `7` hari | `1` hari | Menghapus percakapan tidak aktif di `whatsapp_conversations` (`history`, `slots`, `sender_hash`, `business_phone`) serta mengosongkan `recipient`, `inbound_text`, dan `reply_text` pada `whatsapp_messages` (kecuali yang masih `pending`/`sending`). Baris pesan dan kunci deduplikasi tetap dipertahankan. |
| `WHATSAPP_DEDUP_RETENTION_DAYS` | `14` hari | `7` hari (keras) | Menghapus baris `whatsapp_messages` beserta kunci deduplikasi (`phone_number_id`, `inbound_id`, `outbound_id`) sesudah melewati periode kirim ulang Meta minimal 7 hari (kecuali `pending`/`sending`). |
| `WHATSAPP_TRACE_RETENTION_DAYS` | `14` hari | `1` hari | Menghapus jejak panggilan Gemini di `whatsapp_gemini_calls` (ikut terhapus otomatis bila baris pesan pemicunya lebih dulu dihapus melalui `cascadeOnDelete`). |

Jalankan migrasi Tahap 4 berikut pada database yang sudah memiliki tabel Tahap 3:

```sh
php artisan migrate --path=database/migrations/2026_12_15_000004_add_stage4_reliability_to_whatsapp_messages.php
```

Log aplikasi dan tabel `failed_jobs` tidak ikut dibersihkan oleh perintah ini. Karena itu [AppServiceProvider](../../app/Providers/AppServiceProvider.php) mengaktifkan `zend.exception_ignore_args`, sehingga jejak galat tidak memuat argumen fungsi. Tanpa setelan itu, nomor dan potongan pesan tamu tercatat di keduanya saat database gagal. Pengaturan ini berlaku untuk seluruh aplikasi, termasuk halaman galat di mode debug.

## 4. Urutan kirim pada beberapa worker

Pada kode sebelumnya, kunci baris `whatsapp_conversations` hanya dipegang saat menyusun balasan dan dilepas sebelum request HTTP ke Meta. Jika dua worker memproses dua pesan beruntun (`M1`, `M2`) dari tamu yang sama, worker kedua bisa lebih dulu mengambil kunci percakapan (menukar urutan konteks) atau selesai mengirim ke Meta lebih cepat (balasan kedua menyalip balasan pertama).

Perbaikan pada `SendWhatsAppReply::claimAndPlan()` menutup kedua kondisi balapan tersebut tanpa menahan transaksi database selama panggilan HTTP:

1. Di dalam satu transaksi dengan `whatsapp_conversations` terkunci (`lockForUpdate()`), worker memeriksa apakah ada pesan lebih awal (`id < $message->id`) pada `conversation_id` yang sama dengan status `pending` atau `sending`.
2. Bila masih ada, job untuk `M2` ditunda singkat (`release`) tanpa mengubah keadaan percakapan, tanpa memanggil Gemini, dan tanpa menghitungnya sebagai percobaan kirim (`send_attempts`).
3. Bila tidak ada pesan lebih awal yang masih berjalan, worker menyusun balasan, memajukan keadaan percakapan, mengosongkan `inbound_text`, dan menandai pesan ini `sending` secara atomik dalam transaksi yang sama, baru kemudian mengirim HTTP ke Meta di luar transaksi.
4. Pesan dari tamu berbeda (`conversation_id` berbeda) tidak saling memblokir.

Untuk demo lokal, satu worker tetap cukup dan paling sederhana; bila di produksi dijalankan beberapa worker, penguncian per percakapan ini menjaga urutan keadaan maupun urutan balasan ke Meta.

## 5. Pengujian (U06, U07, U08, retensi dan multi-worker)

Pada 15 Desember 2026, seluruh 155 tes pada `tests/Feature/Chatbot` dan `tests/Concurrency/WhatsAppConcurrencyTest.php` lulus dengan 1.020 pemeriksaan. Pint dan PHPStan lulus dengan 0 galat. Migrasi Tahap 4 (`2026_12_15_000004_add_stage4_reliability_to_whatsapp_messages.php`) juga diuji turun (`migrate:rollback --step=1`) dan naik kembali pada database uji.

```sh
php vendor/bin/pest tests/Feature/Chatbot tests/Concurrency/WhatsAppConcurrencyTest.php
```

| Berkas tes | Cakupan |
| --- | --- |
| [WhatsAppReliabilityTest](../../tests/Feature/Chatbot/WhatsAppReliabilityTest.php) | Retry galat pra-koneksi (cURL 6/7/35/28 connect timeout) tanpa memanggil Gemini dua kali, batas 3 percobaan, `uncertain` untuk timeout baca (cURL 28/52/56) dan HTTP `5xx`, balasan media 7 jenis (U08) tanpa unduh/Gemini/caption bocor, `whatsapp:prune` (`--dry-run`, scrub isi + pertahankan deduplikasi minimal 7 hari, jadwal malam), U06 lengkap, U07 lengkap (worker mati, `sending` terhenti, lewat 24 jam, `WHATSAPP_ENABLED=false` tanpa kirim terlambat), antrean per percakapan, serta log dan `failed_jobs` tanpa nomor atau pesan tamu saat database gagal |
| [WhatsAppConcurrencyTest](../../tests/Concurrency/WhatsAppConcurrencyTest.php) | Dua proses worker PHP sungguhan pada MariaDB memproses dua pesan beruntun dari tamu yang sama secara serentak (`M1` diberi jeda HTTP 350 ms, `M2` 0 ms): terbukti `M2` menunggu, urutan kirim `M1` selalu mendahului `M2`, dan keadaan akhir konsisten |
| [WhatsAppWebhookTest](../../tests/Feature/Chatbot/WhatsAppWebhookTest.php) | Verifikasi webhook, signature, deduplikasi batch, status dini/terlambat, timeout baca, HTTP 429, isolasi konteks antar tamu, dan tautan anti-melingkar |
