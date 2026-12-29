# Tahap 1 — Uji WhatsApp dua arah untuk Dominic Hotel

**Kriteria lulus.** Penguji mengirim satu pesan teks ke nomor uji bot dan menerima tepat satu balasan di chat yang sama. Sejak Tahap 3, balasan disusun oleh mesin percakapan, dan sapaan seperti **Halo Dominic** dibalas dengan menu empat pilihan. Uji ini memeriksa sambungan Meta dan Laravel. Isi dialog dapat diuji tanpa Meta melalui simulator. [Dialog Tahap 3](TAHAP-3-DIALOG.md)

## 1. Siapkan aplikasi dan ponsel uji di Meta

1. Masuk ke Meta for Developers dengan akun yang akan mengelola demo. Selesaikan pendaftaran developer jika diminta. Di **My Apps → Create App**, beri nama misalnya *Dominic Hotel — Prototipe*, pilih **Connect with customers through WhatsApp**, lalu pilih atau buat portofolio bisnis untuk demo. [Dasbor aplikasi](https://developers.facebook.com/apps/) · [Panduan resmi Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started)
2. Di **Kasus penggunaan → Hubungkan di WhatsApp → Ringkasan**, periksa portofolio bisnis dan klik **Lanjutkan**. Buka **Penyiapan dasar → Langkah 1. Cobalah**. Jika **Klaim nomor telepon uji WhatsApp** bertanda **Selesai**, nomor pengirim sudah tersedia.
3. Klik **Buat token** di sebelah **Token akses**. Simpan nilainya di `WHATSAPP_ACCESS_TOKEN` pada `.env` lokal. Salin **Phone Number ID** dari kartu **Nomor uji** dan versi Graph dari URL contoh cURL. Ambil **App Secret** untuk webhook dari pengaturan dasar aplikasi. [Panduan akses Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started)
4. Pada **Kirim pesan dari nomor uji Anda**, buka **Penerima → Pilih nomor penerima**. Pilih atau tambahkan nomor WhatsApp ponsel penguji dan selesaikan verifikasi jika diminta. Untuk uji dari dasbor, pilih templat **Konfirmasi Order**, klik **Kirim pesan**, lalu periksa pesan di ponsel. Uji balasan Laravel dilakukan pada bagian 3 setelah webhook terhubung.

## 2. Hubungkan Laravel

Dari root proyek, isi `.env` lokal. Nilai rahasia cukup berada di komputer demo.

| Variabel | Nilai |
| --- | --- |
| `WHATSAPP_PHONE_NUMBER_ID` | ID aset nomor **From**. WABA ID dipakai saat memeriksa langganan akun. |
| `WHATSAPP_APP_SECRET` | App Secret untuk memeriksa tanda tangan POST dari Meta. |
| `WHATSAPP_ACCESS_TOKEN` | Token untuk mengirim pesan dari nomor uji yang dipilih. |
| `WHATSAPP_GRAPH_VERSION` | Versi lengkap pada URL contoh cURL. Dasbor uji proyek menampilkan `v25.0`. |
| `WHATSAPP_VERIFY_TOKEN` | Nilai acak yang sama di Laravel dan formulir callback Meta. Pada komputer proyek ini nilainya telah disiapkan di `.env`. Untuk instalasi baru, buat nilai acak khusus integrasi. |
| `WHATSAPP_ENABLED` | Set ke `true` untuk sesi uji sesudah konfigurasi lengkap. Nilai awal `false`. |

Untuk database yang sudah memiliki skema Laravel proyek, jalankan keempat migrasi WhatsApp di bawah sesuai urutan. Migrasi yang sudah terpasang dilewati. `whatsapp:status` memeriksa konfigurasi tanpa menampilkan isi token, memastikan hotel ID 1 dengan kode DM aktif, dan menolak database yang belum memiliki tabel percakapan.

```sh
php artisan config:clear
php artisan migrate --path=database/migrations/2026_12_02_000001_create_whatsapp_messages_table.php
php artisan migrate --path=database/migrations/2026_12_14_000001_add_demo_reply_to_whatsapp_messages.php
php artisan migrate --path=database/migrations/2026_12_15_000001_create_whatsapp_conversations_table.php
php artisan migrate --path=database/migrations/2026_12_15_000002_link_whatsapp_messages_to_conversations.php
php artisan migrate --path=database/migrations/2026_12_15_000003_add_gemini_context_and_traces.php
php artisan whatsapp:status
```

Jalankan ketiga proses ini di terminal terpisah dari root proyek. Pakai satu worker WhatsApp untuk demo. Pada komputer Windows proyek ini, `cloudflared` versi 2026.11.2 tersedia di folder pengguna. SHA-256 berkas telah dicocokkan dengan rilis Cloudflare. [Rilis cloudflared](https://github.com/cloudflare/cloudflared/releases/tag/2026.11.2) · [Cloudflare Quick Tunnels](https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/)

```sh
php -S 127.0.0.1:8011 -t public scripts/whatsapp-webhook.php
```

```sh
php artisan queue:work whatsapp --queue=whatsapp --sleep=1
```

```powershell
& "$env:LOCALAPPDATA\DominicChatbot\tools\cloudflared.exe" tunnel --url http://127.0.0.1:8011
```

Salin URL HTTPS yang ditampilkan tunnel dan tambahkan `/webhooks/whatsapp`. Listener pada port 8011 hanya meneruskan GET dan POST ke path itu. URL Quick Tunnel berlaku selama proses tersebut berjalan.

## 3. Daftarkan callback dan uji dari ponsel

1. Di pengaturan webhook WhatsApp pada aplikasi Meta, isi **Callback URL** dengan URL lengkap tadi dan **Verify token** dengan nilai dari `.env`. Pilih **Verify and save**, lalu aktifkan field **messages**. Pastikan aplikasi terhubung ke akun WhatsApp Business yang memiliki nomor uji. [Verifikasi endpoint](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint) · [Langganan aplikasi pada WABA](https://developers.facebook.com/docs/graph-api/reference/whats-app-business-account/subscribed_apps/)
2. Dari WhatsApp pada ponsel penguji, buka nomor uji **From**, lalu kirim satu teks, misalnya **Halo Dominic**. Catat waktu WIB dan hitung balasan yang muncul di chat itu.
3. Jalankan `php artisan whatsapp:status`. Lihat satu baris dengan waktu, hash ID masuk/keluar, dan aksi balasan, misalnya `menu`. `accepted` berarti Meta menerima permintaan API. `delivered` atau `read` merupakan status yang dilaporkan Meta. Penguji mengonfirmasi jumlah balasan yang terlihat di ponsel. [Pengiriman balasan teks](https://www.postman.com/meta/whatsapp-business-platform/request/73yi2uj/send-reply-to-text-message)
4. Catat hasil sesi pada tabel berikut. Setelah selesai, hentikan tunnel, set `WHATSAPP_ENABLED=false`, muat ulang konfigurasi, dan hentikan worker demo. Proses worker yang dijalankan kembali akan membaca konfigurasi baru.

| Waktu WIB | Hash ID masuk | Hash ID keluar | Status Meta | Jumlah balasan terlihat di chat | Hasil |
| --- | --- | --- | --- | --- | --- |
| 14 Desember 2026, 15.32.21 | a6d32192b66b | d55968f5c430 | `failed` · `130497` pukul 15.32.31 | Belum dikonfirmasi penguji | Pesan dari ponsel masuk setelah aplikasi berlangganan event akun WhatsApp uji. Worker memproses satu balasan. Meta melaporkan kegagalan pengiriman ke Indonesia. |

**Uji templat dari dasbor, 2 Desember 2026 pukul 10.13.10 WIB.** Meta melaporkan `failed` dengan kode `130497` untuk tujuan Indonesia (+62). Peristiwa ini adalah status pengiriman templat dari dasbor. Tabel di atas digunakan untuk uji terpisah saat ponsel mengirim pesan ke Laravel dan menerima balasan.

Pemeriksaan baca-saja `health_status` untuk nomor uji menunjukkan aplikasi dan nomor berstatus `AVAILABLE`, sedangkan portofolio bisnis serta akun WhatsApp Business berstatus `BLOCKED`. Pada portofolio, Meta meminta kelengkapan nama legal, negara, dan situs web (`131000`), serta verifikasi bisnis (`141010`). Pada akun WhatsApp Business, Meta melaporkan masalah metode pembayaran untuk percakapan yang dimulai bisnis (`141006`). Status ini berlaku pada saat pemeriksaan. Meta tidak menyebut satu penyebab spesifik yang menghubungkan ketiga temuan dengan pembatasan negara. [Kode galat Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/support/error-codes) · [Status akun untuk pengiriman pesan](https://developers.facebook.com/documentation/business-messaging/whatsapp/support/health-status)

**Tindak lanjut penagihan.** Menurut jawaban dukungan yang diterima tim, Meta mensyaratkan metode pembayaran aktif pada akun uji Dominic untuk mengirim pesan keluar. Pengelola hotel yang berwenang memeriksa akun dan mata uang di [Billing Hub](https://business.facebook.com/latest/billing_hub/) sebelum mengaktifkan penagihan. Setelah aktif, periksa kembali status akun dan uji satu balasan teks dari pesan baru penguji. Untuk pesan layanan sejak 1 Oktober 2026, kuota gratis adalah 1.000 pesan layanan tersampaikan per nomor bisnis per bulan. Periksa sisa kuota dan hasil pengiriman. [Harga Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing#free-tier-of-monthly-service-messages)

## Jika balasan belum muncul

| Gejala | Yang diperiksa |
| --- | --- |
| Webhook melaporkan `failed` dengan kode `130497` | Catat kode dan waktu kejadian untuk tiket peninjauan akun. Ulangi uji dari ponsel setelah Meta mengonfirmasi perubahan kelayakan tujuan Indonesia. |
| Meta menolak callback | Pastikan URL HTTPS masih aktif dan berakhir dengan `/webhooks/whatsapp`, kanal aktif, verify token sama, dan listener berjalan. Saat tunnel baru dibuka, tunggu hingga nama host dapat diakses sebelum menekan **Verify and save**. |
| Tidak ada baris setelah penguji mengirim teks | Pastikan penguji menulis ke nomor uji yang benar. Periksa langganan `messages`, akun WhatsApp yang terhubung, Phone Number ID, App Secret, dan hotel DM aktif. |
| `pending` | Pastikan worker memakai koneksi dan antrean `whatsapp` pada database yang sama dengan webhook. Pesan juga tetap `pending` selama job diulang setelah galat saat menyusun balasan. Setelah tiga percobaan, statusnya menjadi `failed` dengan kode `worker_failed`. |
| `failed` atau `skipped` | Baca kode pada `whatsapp:status`. Untuk `http_401` atau `http_403`, periksa token dan akses ke nomor uji. Untuk `window_closed`, minta penguji mengirim teks baru. |
| `uncertain` | Permintaan mungkin sudah diterima Meta. Periksa status selanjutnya dan chat ponsel. Worker menahan pengiriman ulang untuk menghindari balasan ganda. |

## Bukti pengujian lokal

Seluruh 13 tes khusus WhatsApp lulus dengan 79 pemeriksaan. Tes memproses webhook bertanda tangan, menulis pekerjaan ke antrean database, menjalankan worker dan memeriksa isi permintaan keluar dengan Graph API tiruan. Teks tamu disimpan terenkripsi hanya sampai balasan disusun. Identitas tujuan balasan dienkripsi. Satu baris pesan mengaitkan ID masuk dengan ID balasan. Pada Tahap 1 setiap balasan memakai jendela 24 jam yang dihitung dari pesan pemicunya.

```sh
php vendor/bin/pest tests/Feature/Chatbot/WhatsAppWebhookTest.php
```

Uji HTTP loopback juga menjalankan listener dan worker di proses terpisah pada MariaDB sementara. Dua POST identik menghasilkan satu permintaan balasan ke Graph tiruan. Callback status sintetis memperbarui baris yang sama ke `delivered`. Delapan URL di luar webhook, termasuk halaman admin dan API mobile, menghasilkan HTTP 404. Bukti pengiriman melalui Meta diisi dari ponsel pada bagian 3.

Pada 2 Desember 2026, callback juga diuji dari luar listener melalui URL HTTPS Quick Tunnel dengan kredensial sintetis. GET mengembalikan challenge yang sama persis, POST bertanda tangan mendapat HTTP 200, dan akses ke `/admin` mendapat HTTP 404. Tunnel sudah ditutup. Buat URL baru untuk pendaftaran callback di dasbor Meta.

Pada pemeriksaan proyek, Pint dan PHPStan lulus. Eksekusi awal Pest meluluskan 1.033 dari 1.057 tes. Sebanyak 24 tes impor lama memerlukan skema kedua `dominic_legacy_test` pada MariaDB sementara. Setelah skema disiapkan, semua 24 tes tersebut lulus pada eksekusi ulang dengan 140 pemeriksaan.

**Pemeriksaan ulang 15 Desember 2026.** Berkas tes webhook kini berisi 16 tes dengan 98 pemeriksaan, dan seluruh 36 tes di `tests/Feature/Chatbot` lulus dengan 196 pemeriksaan. Dua tes baru memeriksa pesan yang waktunya sedikit lebih maju dari jam server dan galat saat menyusun balasan, yang harus diulang tanpa status `uncertain`. `phpunit.xml` mengunci variabel `WHATSAPP_*` dan `GEMINI_API_KEY`, sehingga isi `.env` lokal tidak memengaruhi hasil tes. Pint dan PHPStan lulus tanpa galat. Seluruh suite Pest meluluskan 1.226 tes dengan 8.189 pemeriksaan.

**Pemeriksaan Tahap 3, 15 Desember 2026.** Berkas tes webhook kini berisi 21 tes. Tes baru memeriksa isian yang terpisah untuk dua pengirim, teks tamu terenkripsi yang dikosongkan setelah balasan disusun, awal ulang setelah 24 jam, tautan admin yang sama dengan nomor bot, dan kolom aksi pada `whatsapp:status`. Pemeriksaan bahwa payload antrean tidak memuat nomor maupun teks tamu kini memeriksa keduanya satu per satu. Seluruh 89 tes chatbot lulus dengan 524 pemeriksaan, dan seluruh suite Pest meluluskan 1.279 tes dengan 8.517 pemeriksaan. [Bukti Tahap 3](TAHAP-3-DIALOG.md#6-bukti-pengujian-lokal)
