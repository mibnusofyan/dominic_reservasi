# Tahap 3 — Dialog WhatsApp dan serah-terima ke admin

**Kriteria lulus.** Empat pilihan menu berfungsi, penguji bisa langsung meminta admin, dan ringkasan yang terkirim sesuai pilihan terakhir tamu. Admin meninjau redaksi dan menerima satu handoff percobaan dari ponsel. [Rencana pengembangan](RENCANA-PENGEMBANGAN.md)

**Status 15 Desember 2026.** Dialog, isian lintas pesan, FAQ dan draf admin lulus tes otomatis dan dapat dicoba di terminal melalui simulator. Tinjauan redaksi oleh admin dan handoff percobaan dari ponsel menunggu balasan bot dapat terkirim. Pengiriman melalui Meta masih gagal dengan kode `130497`. [Bukti Tahap 1](TAHAP-1-WHATSAPP.md)

## 1. Alur percakapan

Worker WhatsApp dan simulator memakai satu mesin percakapan, [ChatEngine](../../app/Domain/WhatsApp/ChatEngine.php). Mesin menerima keadaan percakapan dan teks tamu, lalu mengembalikan keadaan baru, teks balasan, dan aksi yang dicatat. Data hotel dibaca dari hotel ID 1 melalui [DominicInventory](../../app/Domain/WhatsApp/DominicInventory.php), dan jawaban kebijakan diambil dari [FAQ yang disetujui](data/faq-operasional.csv).

| Tahap | Bot sedang… | Balasan singkat yang dikenali |
| --- | --- | --- |
| `menu` | Menampilkan empat pilihan | `1`–`4`, atau kata seperti “informasi”, “kamar” dan “cek harga” |
| `info` | Menampilkan alamat, peta, fasilitas dan 24 topik FAQ | Nomor topik |
| `rooms` | Menampilkan varian kamar Dominic | Nomor kamar untuk melihat detail |
| `collect` | Menanyakan isian yang masih kurang | Jawaban singkat untuk pertanyaan terakhir, misalnya “16” atau “dua” |
| `confirm` | Meminta konfirmasi tanggal, jumlah kamar dan jumlah tamu | “ya” untuk mencari, atau perubahan isian |
| `results` | Menampilkan hasil pencarian bernomor | Nomor pilihan, atau “saya ambil kamarnya” |

Pesan berikut dikenali di setiap tahap.

| Pesan tamu | Hasil |
| --- | --- |
| “menu”, “halo”, “selamat pagi” | Menu ditampilkan. Isian yang sudah ada tetap tersimpan. |
| “admin”, “hubungi admin”, “resepsionis”, “cs” | Draf ringkasan dan tautan admin disusun dari isian yang ada. |
| “batal”, “ulang”, “hapus” | Isian dihapus, lalu menu ditampilkan. |
| “terima kasih” | Bot menutup dengan singkat. |
| “mau booking”, “pesan sekarang” | Bot mengarahkan ke admin. Jika hasil pencarian memuat beberapa pilihan, bot meminta nomor pilihan terlebih dahulu. |

Pesan yang tidak dikenali mendapat menu. Bila mode demo aktif, pesan itu diteruskan ke Gemini setelah lolos penyaring data pribadi. Fungsi yang dipilih Gemini dijalankan oleh mesin yang sama, sehingga angka dan tautan tetap dibentuk Laravel. Rinciannya ada di [Tahap 2M](TAHAP-2M-GEMINI.md).

## 2. Isian lintas pesan

Bot menyimpan tanggal check-in, tanggal check-out, jumlah kamar dan jumlah tamu dari pesan-pesan sebelumnya. Bot hanya menanyakan isian yang masih kurang, lalu meminta konfirmasi sebelum mencari. Contoh berikut dibaca pada hari Sabtu, 12 Desember 2026.

| Bentuk | Contoh yang dikenali |
| --- | --- |
| Kata relatif | “hari ini”, “besok”, “lusa” |
| Nama hari | “Senin” menjadi 14 Desember 2026 |
| Tanggal | “12 Desember”, “20/12”, “2026-12-20”, dan “3 Januari” yang menjadi 2027 |
| Rentang | “12-14 Desember”, “tanggal 14 s.d. 16”, “check in 20/12 check out 22/12/2026” |
| Malam, kamar, tamu dan extra bed | “2 malam”, “dua kamar”, “4 orang”, “berdua”, “2 dewasa 1 anak” (3 tamu), “2 extra bed”, “2 kasur tambahan”, serta “tanpa extra bed” untuk menghapusnya |

- Tanggal tunggal mengisi isian yang sedang ditanyakan. Jika keempat isian sudah lengkap, tanggal itu menggeser masa inap dengan jumlah malam yang sama.
- Nama hari tepat di depan tanggal, misalnya “Jumat 18 Desember” atau “Sabtu tanggal 19 Desember”, dibaca sebagai satu tanggal, dan tanggalnya yang dipakai bila nama harinya tidak cocok.
- Perubahan setelah hasil pencarian memerlukan konfirmasi ulang. Pencarian berikutnya memakai nilai terakhir.
- Tanggal yang sudah lewat, tanggal yang tidak ada di kalender, check-out yang tidak sesudah check-in, dan jumlah 0 ditolak dengan penjelasan.
- Tanggal lahir tidak dibaca sebagai tanggal menginap, misalnya “saya lahir 17-08-1990” atau “17 Agustus tanggal lahir saya”. Tanggal yang diberi keterangan check-in atau check-out tetap dibaca sebagai tanggal menginap. Bila keduanya tidak bisa dibedakan, misalnya “17 Agustus tanggal lahir saya, 20 Desember”, tidak ada tanggal yang dibaca. Tanggal yang lewat lebih dari setahun ditolak tanpa diulang di balasan, karena teks balasan disimpan tanpa enkripsi.
- Permintaan lebih dari 7 malam, 5 kamar, 10 tamu atau 5 extra bed diteruskan ke admin, sesuai batas pada [config/booking.php](../../config/booking.php).
- Bila tamu meminta extra bed, subtotal extra bed ditampilkan terpisah dari subtotal kamar pada hasil pencarian dan ikut dimuat dalam draf handoff ke admin.
- Percakapan yang tidak menerima pesan selama 24 jam dimulai lagi dari awal.

## 3. Serah-terima ke admin

Draf ringkasan hanya memuat data yang sudah diberikan tamu. Contoh dari alur utama di bagian 5:

> Halo Admin Dominic Hotel Purwokerto, saya ingin menanyakan reservasi untuk 12–14 Desember 2026, 2 kamar, 4 tamu. Pilihan saya Deluxe Double. Mohon cek kembali ketersediaan dan harga akhirnya.

- Tautan dibentuk dari `mobile_phone` hotel ID 1 dengan format `https://wa.me/<nomor>?text=<draf>`. Tamu memeriksa draf di chat admin, lalu menekan **Kirim**.
- Nomor admin dibandingkan dengan nomor bot dari `metadata.display_phone_number` pada webhook. Jika keduanya sama atau nomor admin kosong, bot menampilkan telepon dan email publik hotel. Jika keduanya juga kosong, bot meminta tamu menghubungi resepsionis.
- `staff_whatsapp_number` dan `reservation_email` adalah kontak internal dan tidak pernah ditampilkan.
- Setiap serah-terima ditutup dengan jam layanan dari topik FAQ 23.
- Aksi `admin` yang tercatat hanya membuktikan tautan telah ditawarkan. Penerimaan draf dibuktikan oleh admin di perangkatnya.

## 4. Penyimpanan dan privasi

| Data | Isi dan aturan |
| --- | --- |
| `whatsapp_conversations` | Satu baris per pasangan `phone_number_id` dan pengirim. Pengirim disimpan sebagai HMAC-SHA256 berkunci aplikasi, bukan nomornya. Baris ini juga memuat hotel, nomor bot dari webhook, tahap, isian dalam JSON, dan waktu pesan tamu terakhir. |
| `whatsapp_messages.inbound_text` | Teks tamu disimpan terenkripsi hanya sampai balasan selesai disusun. Kolom ini dikosongkan ketika balasan disusun, pesan dilewati, atau pekerjaan gagal. |
| `whatsapp_messages.reply_text` dan `reply_action` | Balasan yang dikirim dan aksi mesin, misalnya `menu`, `collect`, `search` atau `admin`. Kolom **Aksi** pada `php artisan whatsapp:status` menampilkan aksi tersebut. |
| Antrean | Payload pekerjaan hanya memuat ID baris pesan. |

Worker mengunci baris percakapan saat menyusun balasan, sehingga dua pesan dari pengirim yang sama tidak membaca keadaan yang sudah usang. Waktu pesan lama tidak memundurkan batas 24 jam. Demo memakai satu worker. Urutan kirim pada beberapa worker sekaligus diuji pada Tahap 4.

Untuk database yang sudah memiliki tabel `whatsapp_messages`, jalankan migrasi Tahap 3 berikut.

```sh
php artisan migrate --path=database/migrations/2026_12_15_000001_create_whatsapp_conversations_table.php
php artisan migrate --path=database/migrations/2026_12_15_000002_link_whatsapp_messages_to_conversations.php
php artisan migrate --path=database/migrations/2026_12_15_000003_add_gemini_context_and_traces.php
```

## 5. Mencoba alur tanpa WhatsApp

`chatbot:chat` menjalankan mesin yang sama di terminal. Simulator membaca database aplikasi, tidak menyimpan percakapan atau pesan, dan tidak menghubungi Meta. Gemini hanya dipanggil pada kondisi yang sama dengan WhatsApp.

```sh
php artisan chatbot:chat
```

Ketik pesan seperti di WhatsApp. `/reset` memulai ulang percakapan dan `/keluar` menutup simulator.

| Opsi | Kegunaan |
| --- | --- |
| `--message="…"` | Mengirim pesan berurutan lalu berhenti. Ulangi opsi ini untuk setiap pesan. |
| `--date="2026-12-12 09:00"` | Menetapkan waktu WIB yang dianggap sekarang, misalnya agar tanggal uji belum lewat. |
| `--bot-phone=…` | Memeriksa tautan admin yang mengarah ke nomor bot sendiri. |
| `-v` | Menampilkan aksi dan tahap setelah setiap balasan. |

Transkrip berikut dihasilkan dari [fixture inventaris uji](data/inventaris-dua-hotel-v1.csv) pada Sabtu, 12 Desember 2026 pukul 09.00 WIB. Database aplikasi proyek tidak memuat fixture ini, sehingga hasil dari database lokal dapat berbeda.

```text
Anda: 3
Bot: Saya bantu cek harga dan ketersediaan kamar.
Tanggal berapa Anda ingin check-in? Contoh: besok, 20 Desember, atau 20/12.

Anda: Ada kamar untuk 4 orang besok?
Bot: Tercatat: check-in Minggu, 13 Desember 2026; 4 tamu.
Sampai tanggal berapa Anda menginap? Contoh: 22 Desember, atau 2 malam.

Anda: maaf, check-in 12 Desember
Bot: Tercatat: check-in Sabtu, 12 Desember 2026; 4 tamu.
Sampai tanggal berapa Anda menginap? Contoh: 22 Desember, atau 2 malam.

Anda: sampai 14 desember
Bot: Tercatat: check-in Sabtu, 12 Desember 2026; check-out Senin, 14 Desember 2026; 4 tamu.
Berapa kamar yang Anda perlukan?

Anda: 2
Bot: Mohon periksa data pencarian berikut:
• Check-in: Sabtu, 12 Desember 2026
• Check-out: Senin, 14 Desember 2026 (2 malam)
• 2 kamar untuk 4 tamu
Balas *ya* untuk mengecek harga dan ketersediaan, atau kirim perubahan, misalnya “3 tamu” atau “check-out 15 Desember”.

Anda: ya
Bot: Hasil saat dicek untuk Sabtu, 12 Desember 2026 sampai Senin, 14 Desember 2026 (2 malam), 2 kamar, 4 tamu:
1. Deluxe Double — perkiraan subtotal kamar Rp1.500.000
2. Studio — tarif untuk tanggal ini perlu dikonfirmasi admin
• Superior Twin — jatah daring belum cukup untuk seluruh tanggal
• Kamar Solo — kapasitas belum cukup untuk 4 tamu dalam 2 kamar
Harga dan ketersediaan dapat berubah sampai dikonfirmasi admin. Balas nomor pilihan untuk menyiapkan pesan ke admin, atau kirim perubahan tanggal, jumlah kamar, atau tamu.

Anda: 1
Bot: Pilihan Anda: Deluxe Double.
Silakan lanjutkan dengan admin Dominic Hotel Purwokerto melalui tautan berikut. Periksa draf pesannya, lalu tekan Kirim:
https://wa.me/6285858778888?text=Halo%20Admin%20Dominic%20Hotel%20Purwokerto%2C%20saya%20ingin%20…
Ringkasan: Halo Admin Dominic Hotel Purwokerto, saya ingin menanyakan reservasi untuk 12–14 Desember 2026, 2 kamar, 4 tamu. Pilihan saya Deluxe Double. Mohon cek kembali ketersediaan dan harga akhirnya.
Resepsionis melayani 24 jam setiap hari. WhatsApp staf hotel aktif setiap hari pukul 08.00–22.00 WIB; di luar jam tersebut silakan telepon (0281) 6574888.
```

Nomor admin pada transkrip adalah nomor uji dari tes. Tautan dipendekkan dengan “…” agar mudah dibaca.

## 6. Bukti pengujian lokal

Pada 15 Desember 2026, seluruh 89 tes di `tests/Feature/Chatbot` lulus dengan 524 pemeriksaan. Jumlah itu mencakup 45 tes mesin percakapan, 3 tes simulator, dan 21 tes webhook. Pint dan PHPStan lulus tanpa galat. Seluruh suite Pest meluluskan 1.279 tes dengan 8.517 pemeriksaan. Kedua migrasi Tahap 3 juga diuji turun dan naik kembali pada database uji: saat rollback, kolom `demo_reply` kembali dan tabel percakapan terhapus.

```sh
php vendor/bin/pest tests/Feature/Chatbot
```

| Berkas tes | Cakupan |
| --- | --- |
| [ChatEngineTest](../../tests/Feature/Chatbot/ChatEngineTest.php) | Menu, informasi hotel, FAQ, daftar dan detail kamar, alur U02 sampai draf admin, perubahan isian, penolakan tanggal, tanggal lahir, batas pencarian, admin dari setiap tahap, kontak cadangan tanpa kontak internal, usulan fungsi Gemini, dan pembacaan tanggal |
| [ChatSimulatorTest](../../tests/Feature/Chatbot/ChatSimulatorTest.php) | Mode pesan berurutan tanpa penyimpanan dan tanpa request keluar, mode interaktif, format tanggal yang salah, dan hotel nonaktif |
| [WhatsAppWebhookTest](../../tests/Feature/Chatbot/WhatsAppWebhookTest.php) | Isian terpisah untuk dua pengirim, teks tamu terenkripsi yang dikosongkan setelah balasan disusun, awal ulang setelah 24 jam, dan tautan admin yang sama dengan nomor bot dari webhook |

## 7. Yang masih terbuka

- Admin meninjau redaksi dan menerima satu handoff percobaan dari ponsel setelah balasan Meta dapat terkirim.
- Extra bed opsional sudah didukung di dialog, hasil pencarian (subtotal terpisah), penerusan argumen Gemini, dan draf handoff admin.
- Konteks beberapa giliran dan penyaring data pribadi untuk Gemini selesai pada [Tahap 2M](TAHAP-2M-GEMINI.md).
- Balasan untuk pesan media, masa simpan percakapan, dan urutan kirim pada beberapa worker selesai pada [Tahap 4](TAHAP-4-KEANDALAN.md).
