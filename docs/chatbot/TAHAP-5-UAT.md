# Tahap 5 — UAT, panduan demo dan serah terima

Dokumen ini merangkum kesiapan prototipe chatbot WhatsApp Dominic Hotel Purwokerto terhadap seluruh kriteria penerimaan **U01–U11** ([Rencana pengembangan §6](RENCANA-PENGEMBANGAN.md#6-uji-penerimaan-dan-keputusan-rilis)), cara menjalankan demo, daftar isu terbuka, dan prasyarat keputusan kelayakan pilot.

**Status 23 Desember 2026.** Seluruh cakupan teknis **U01–U11**, dukungan `extra_beds` pada dialog dan draf admin, retensi terjadwal, dan uji konkurensi dua worker lulus pada pengujian otomatis. Pengujian langsung dengan kunci Gemini asli (`gemini-3.5-flash-lite`, `dm-context-v3`, `dm-tools-v1`) lulus lewat `chatbot:chat -v` dan mencapai **100% (10/10)** pada [contoh-evaluasi.jsonl](data/contoh-evaluasi.jsonl). UAT langsung di ponsel tamu dan admin serta evaluasi set independen masih menunggu pembukaan pengiriman Meta (kode `130497`) dan penjadwalan penguji.

## 1. Matriks pemenuhan U01–U11

| ID | Ringkasan skenario | Bukti tes otomatis | Status UAT lapangan |
| --- | --- | --- | --- |
| **U01** | Isolasi tenant hotel ID 1 (DM); Cor (ID 2), nomor bisnis asing, dan hotel nonaktif tidak dilayani | Lulus — [DominicInventoryTest](../../tests/Feature/Chatbot/DominicInventoryTest.php), [InventoryFixtureTest](../../tests/Feature/Chatbot/InventoryFixtureTest.php), [ChatEngineTest](../../tests/Feature/Chatbot/ChatEngineTest.php), [WhatsAppWebhookTest](../../tests/Feature/Chatbot/WhatsAppWebhookTest.php) | Siap verifikasi di ponsel |
| **U02** | Isian lintas pesan WIB (“besok untuk dua orang”), koreksi tanggal, rentang tidak valid, isolasi dua tamu bersamaan | Lulus — [ChatEngineTest](../../tests/Feature/Chatbot/ChatEngineTest.php), [WhatsAppWebhookTest](../../tests/Feature/Chatbot/WhatsAppWebhookTest.php) | Teruji di simulator `chatbot:chat -v`; menunggu ponsel |
| **U03** | Fixture 12–14 Des, 2 kamar 4 tamu: Deluxe Double **Rp1.500.000**, extra bed terpisah **Rp900.000**, `rate_not_set`, `sold_out`, `too_small` | Lulus — [InventoryFixtureTest](../../tests/Feature/Chatbot/InventoryFixtureTest.php), [DominicInventoryTest](../../tests/Feature/Chatbot/DominicInventoryTest.php), [ChatEngineTest](../../tests/Feature/Chatbot/ChatEngineTest.php) | Siap verifikasi dengan fixture |
| **U04** | “Pesan sekarang” sesudah pencarian dan “admin” langsung menghasilkan kontak publik tepat dan draf sesuai pilihan terakhir | Lulus — [ChatEngineTest](../../tests/Feature/Chatbot/ChatEngineTest.php), [WhatsAppWebhookTest](../../tests/Feature/Chatbot/WhatsAppWebhookTest.php) | Menunggu admin menerima draf & membalas di ponsel (`130497`) |
| **U05** | Seluruh alur U04 (termasuk extra bed) meninggalkan `bookings`, `booking_rooms`, `booking_nights`, `payments`, `room_rates`, dan `extrabed_rates` identik; tidak ada booking/invoice | Lulus — [UatRegressionTest](../../tests/Feature/Chatbot/UatRegressionTest.php) | Terverifikasi di DB uji terisolasi |
| **U06** | Webhook ulang, payload majemuk pesan + status, tanda tangan salah atau hilang | Lulus — [WhatsAppReliabilityTest](../../tests/Feature/Chatbot/WhatsAppReliabilityTest.php), [WhatsAppWebhookTest](../../tests/Feature/Chatbot/WhatsAppWebhookTest.php) | Siap verifikasi di webhook nyata |
| **U07** | Gangguan baca data inventaris (tidak mengarang harga), worker mati, timeout baca (`uncertain`), lewat 24 jam, `WHATSAPP_ENABLED=false` | Lulus — [WhatsAppReliabilityTest](../../tests/Feature/Chatbot/WhatsAppReliabilityTest.php), [UatRegressionTest](../../tests/Feature/Chatbot/UatRegressionTest.php), [WhatsAppConcurrencyTest](../../tests/Concurrency/WhatsAppConcurrencyTest.php) | Terverifikasi lokal termasuk 2 worker MariaDB |
| **U08** | Topik FAQ belum disetujui/di luar daftar, pesan media 7 jenis tanpa unduh/Gemini, nomor admin kosong atau sama dengan bot | Lulus — [WhatsAppReliabilityTest](../../tests/Feature/Chatbot/WhatsAppReliabilityTest.php), [UatRegressionTest](../../tests/Feature/Chatbot/UatRegressionTest.php), [ChatEngineTest](../../tests/Feature/Chatbot/ChatEngineTest.php) | Siap verifikasi media dari ponsel |
| **U09** | Pertanyaan bebas baru, booking tersirat, permintaan langsung admin, perbandingan Gemini vs baseline | Lulus — [GeminiContextTest](../../tests/Feature/Chatbot/GeminiContextTest.php) + uji kunci asli `chatbot:chat -v` dan `chatbot:evaluate` (**10/10**, 0 galat, `dm-context-v3`) | Menunggu evaluasi set independen (48 FAQ + 12 operasional) & percakapan bebas dari ponsel |
| **U10** | Respons Gemini 429, timeout, fungsi di luar kontrak, lalu perubahan tarif fixture dan pemulihan dengan subtotal Laravel terbaru pada model free tier tetap | Lulus — [UatRegressionTest](../../tests/Feature/Chatbot/UatRegressionTest.php), [GeminiContextTest](../../tests/Feature/Chatbot/GeminiContextTest.php), [GeminiAssistantTest](../../tests/Feature/Chatbot/GeminiAssistantTest.php) | Terverifikasi lokal |
| **U11** | Data pribadi sintetis (telepon, NIK, rekening, email, OTP, nama, alamat) ditahan lokal, tidak dikirim ke Gemini/log, handoff tetap ditawarkan | Lulus — [GeminiContextTest](../../tests/Feature/Chatbot/GeminiContextTest.php), [ChatEngineTest](../../tests/Feature/Chatbot/ChatEngineTest.php), [WhatsAppReliabilityTest](../../tests/Feature/Chatbot/WhatsAppReliabilityTest.php) (log saat database gagal) + teruji di `chatbot:chat -v` (0 token, 0 request) | Siap verifikasi di ponsel |

## 2. Cara menjalankan demo dan evaluasi

### A. Persiapan lingkungan & migrasi

Pastikan MariaDB aktif (`docker compose up -d`) dan seluruh migrasi termasuk 4 migrasi WhatsApp sudah dijalankan:

```sh
php artisan migrate
```

Isi variabel berikut pada `.env` lokal (jangan pernah menaruh nilai rahasia di git):

- Mode terminal / Gemini saja: `WHATSAPP_GEMINI_DEMO=true`, `GEMINI_API_KEY=<kunci>`
- Mode WhatsApp penuh: `WHATSAPP_ENABLED=true`, `WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_VERIFY_TOKEN`, `WHATSAPP_APP_SECRET`, `WHATSAPP_ACCESS_TOKEN`, `WHATSAPP_GRAPH_VERSION`
- Retensi (opsional, nilai awal aman): `WHATSAPP_CONTENT_RETENTION_DAYS=7`, `WHATSAPP_DEDUP_RETENTION_DAYS=14`, `WHATSAPP_TRACE_RETENTION_DAYS=14`

### B. Demo percakapan & evaluasi di terminal (tanpa Meta)

```sh
# Simulator interaktif dengan jejak aksi, tahap, model dan token
php artisan chatbot:chat -v

# Validasi pengembangan (10 contoh sintetis)
php artisan chatbot:evaluate --cases=docs/chatbot/data/contoh-evaluasi.jsonl --date="2026-12-12 09:00"

# Evaluasi akhir oleh penguji (berkas set independen disimpan di luar repo)
php artisan chatbot:evaluate --cases=<path-set-independen.jsonl> --date="2026-12-12 09:00" --output=<path-laporan.json>
```

### C. Demo WhatsApp dua arah & pemantauan

1. Jalankan listener webhook terisolasi (`scripts/whatsapp-webhook.php`) dan arahkan HTTPS tunnel hanya ke listener tersebut (rincian di [TAHAP-1-WHATSAPP.md](TAHAP-1-WHATSAPP.md)).
2. Jalankan worker antrean khusus WhatsApp:
   ```sh
   php artisan queue:work whatsapp --queue=whatsapp --tries=25 --timeout=30
   ```
3. Pantau status pesan & jejak Gemini dengan ID tersamar:
   ```sh
   php artisan whatsapp:status
   ```
4. Pratinjau atau jalankan pembersihan retensi secara manual (terjadwal otomatis pukul `03:50` WIB):
   ```sh
   php artisan whatsapp:prune --dry-run
   php artisan whatsapp:prune
   ```

### D. Menutup sesi demo dengan aman

1. Ubah `WHATSAPP_ENABLED=false` di `.env`.
2. Muat ulang konfigurasi dan mulai ulang worker (`php artisan config:clear`, `php artisan queue:restart`).
3. Hentikan tunnel HTTPS. Pekerjaan yang tertunda di antrean akan ditandai `skipped (disabled)` dan tidak akan terkirim terlambat saat fitur dinyalakan kembali.

## 3. Lembar pencatatan UAT ponsel (untuk penguji tamu & admin)

Gunakan identitas dan nomor uji sintetis; samarkan nomor/ID pada tangkapan layar dan laporan.

| ID | Peran penguji | Input sintetis | Hasil diharapkan | Hasil aktual (diisi saat UAT ponsel) | Status |
| --- | --- | --- | --- | --- | --- |
| U01–U03 | Tamu | Cari kamar Dominic 12–14 Des, 2 kamar, 4 tamu, 2 extra bed | Subtotal kamar & extra bed terpisah, hanya hotel ID 1 | *(menunggu Meta `130497`)* | Tertunda |
| U04–U05 | Tamu + Admin | Pilih kamar, buka tautan `wa.me`, tekan **Kirim**, admin membalas | Draf tepat diterima admin; tidak ada booking/invoice otomatis di DB | *(menunggu Meta `130497`)* | Tertunda |
| U08 | Tamu | Kirim foto/stiker/voice note ke bot | Bot membalas singkat hanya membaca teks + `*menu*` & admin | *(menunggu Meta `130497`)* | Tertunda |
| U09 | Tamu | Pertanyaan bebas baru & niat booking tersirat | Jawaban sesuai FAQ resmi, ID model & token tercatat di `whatsapp:status`, booking berakhir di admin | *(uji `chatbot:chat -v` & `contoh-evaluasi.jsonl` 10/10 lulus; ponsel menunggu `130497`)* | Sebagian |
| U11 | Tamu | Kirim nomor telepon / email sintetis | Ditahan lokal (`private_data`, 0 token), diarahkan ke admin | *(uji `chatbot:chat -v` lulus; ponsel menunggu `130497`)* | Sebagian |

## 4. Isu terbuka & keputusan kelayakan pilot

### Isu terbuka sebelum prototipe dinyatakan selesai penuh

1. **Pengiriman Meta terblokir kode `130497`** — perlu aktivasi metode pembayaran pada akun WhatsApp Business Meta agar balasan bot dapat terkirim ke ponsel penguji (menutup Tahap 1, handoff ponsel Tahap 3, dan UAT ponsel Tahap 5).
2. **Evaluasi set independen Tahap 2M** — penguji menjalankan `chatbot:evaluate` pada set independen 48 FAQ + 12 operasional (di luar repo) terhadap kandidat terkunci `gemini-3.5-flash-lite` / `dm-context-v3` / `dm-tools-v1`, serta melengkapi metadata pembekuan di [TAHAP-0-DATA-DAN-SOP.md](TAHAP-0-DATA-DAN-SOP.md).
3. **Tinjauan redaksi oleh admin Dominic Hotel** — admin meninjau teks balasan (menu, konfirmasi, hasil, extra bed, media, draf handoff) dan memverifikasi satu handoff nyata di perangkatnya.

### Prasyarat sebelum pilot dengan tamu sungguhan

- Penetapan nomor WhatsApp operasional bot (terpisah dari nomor admin publik) dan endpoint HTTPS permanen (bukan Quick Tunnel).
- Penetapan kebijakan pemrosesan data dan tingkat layanan Gemini berbayar (free tier Google melarang data pribadi/sensitif tamu sungguhan).
- Persetujuan hotel atas angka retensi akhir `whatsapp:prune` (saat ini awal: isi 7 hari, jejak 14 hari, deduplikasi 14 hari dengan batas bawah 7 hari), pemilik pembaruan FAQ, jam operasional staf, dan anggaran operasional.

## 5. Bukti regresi otomatis (23 Desember 2026)

- **Pint (`composer lint`)**: lulus.
- **PHPStan (`composer analyse`)**: lulus (0 galat).
- **Suite chatbot + konkurensi WhatsApp**: seluruh **173 tes** lulus dengan **1.120 pemeriksaan** (172 tes `tests/Feature/Chatbot` + 1 tes `tests/Concurrency/WhatsAppConcurrencyTest.php`). Ditambah 41 tes (`tests/Unit`, `PaymentLogRetentionTest`, `BookingConcurrencyTest`) yang juga lulus. *(Suite penuh seluruh repositori via `composer check` berjalan otomatis pada CI GitHub Actions.)*
