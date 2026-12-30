# Tahap 2M — Integrasi dan evaluasi Gemini

Dokumen ini mencatat cara Laravel meneruskan pesan bebas ke Gemini, cara data pribadi ditahan, jejak yang disimpan, dan cara membandingkan Gemini dengan baseline. Rencana dan kriteria lulus ada di [RENCANA-PENGEMBANGAN §2.2](RENCANA-PENGEMBANGAN.md#22-pekerjaan-modelling-dan-kriteria-lulus).

| Versi | Nilai |
| --- | --- |
| Model | `gemini-3.5-flash-lite` melalui Gemini Developer API, mode function calling `ANY` |
| Prompt | `dm-context-v3` ([GeminiAssistant](../../app/Domain/WhatsApp/GeminiAssistant.php)) |
| Kontrak fungsi | `dm-tools-v1`: `faq`, `catalog`, `availability`, `admin`, `clarify` ([GeminiTools](../../app/Domain/WhatsApp/GeminiTools.php)) |
| Data FAQ | [faq-operasional.csv](data/faq-operasional.csv), SHA-256 `4f64d2c4…b13b9f` |

## 1. Kapan Gemini dipanggil

Mesin percakapan lebih dulu menangani perintah menu, admin, batal, jawaban tahap berjalan, isian pencarian dan niat memesan secara lokal. Gemini hanya dipanggil untuk pesan yang tidak dikenali, dan hanya bila `WHATSAPP_GEMINI_DEMO=true` serta `GEMINI_API_KEY` terisi. Satu pesan tamu menghasilkan paling banyak satu request Gemini.

| Kondisi | Hasil untuk tamu | Status jejak |
| --- | --- | --- |
| Teks memuat data pribadi | Tautan admin dengan penjelasan, tanpa request ke Gemini | `private_data` |
| Teks lebih dari 600 karakter atau kosong | Menu | `too_long`, `empty` |
| Kunci kosong atau hotel ID 1 tidak aktif | Menu dengan permintaan maaf | `missing_key`, `hotel_inactive` |
| HTTP 429, galat HTTP lain, timeout | Menu dengan permintaan maaf | `http_429`, `http_NNN`, `connection` |
| Bukan tepat satu fungsi, fungsi atau argumen di luar kontrak | Menu dengan permintaan maaf | `invalid_call` |
| Fungsi sah | Laravel menjalankan fungsi dan merender jawabannya | `ok` |

Balasan cadangan tidak dihitung sebagai keberhasilan model.

## 2. Penyaring data pribadi

[PrivacyFilter](../../app/Domain/WhatsApp/PrivacyFilter.php) menahan teks yang memuat:

- sepuluh angka atau lebih, boleh dipisah spasi, titik atau tanda hubung (telepon, NIK, kartu, rekening);
- nomor telepon berawalan 0, 62 atau kode negara dengan pemisah bebas, misalnya “0812 - 3456 - 7890” dan “(0281) 555-6175”;
- alamat email;
- kata sandi, OTP, CVV atau PIN;
- kata identitas atau pembayaran (NIK, KTP, paspor, rekening, kartu, VA) yang diikuti angka;
- tanggal lahir, baik kata “lahir” berada di depan maupun di belakang tanggalnya, serta tanggal lengkap dengan tahun 2019 ke bawah tanpa kata “lahir”;
- perkenalan nama (“nama saya”, “atas nama”) dan nama yang tampak dari huruf besarnya, misalnya “saya Budi Santoso dari Tegal” atau satu baris “Budi Santoso”;
- alamat pribadi, juga tanpa kata “alamat” bila nama jalan diikuti nomor rumah, blok, RT atau RW.

Tanggal menginap (`2026-12-12`, `20/12/2026`), jam dan harga rupiah dihapus sebelum nomor dicari, sehingga pertanyaan ketersediaan tetap dapat diteruskan.

Penyaring bersifat heuristik dan sengaja berhati-hati, sehingga ada dua batas:

- Nama yang ditulis dengan huruf kecil tanpa kata pengantar, misalnya “saya budi”, tidak dikenali. Pengujian UAT tetap memakai data sintetis.
- Pesan pendek yang setiap katanya berhuruf besar bisa ikut tertahan bila katanya tidak ada di daftar kata umum pada kelas tersebut. Tamu tetap mendapat tautan admin.

## 3. Konteks percakapan

Gemini menerima instruksi sistem berisi aturan jawaban (termasuk larangan menebak jumlah kamar atau tamu), tanggal hari ini (WIB), tahap dialog, isian yang sudah diketahui, isian wajib yang masih kosong, isian yang sedang ditanyakan dan daftar topik FAQ. Pada tahap `collect`, usulan `availability` ditolak sebagai `invalid_call` bila `rooms` atau `guests` masih kosong di state dan tidak disebut di riwayat maupun pesan terakhir tamu. Isi percakapan berupa tiga giliran terakhir (tamu dan bot), lalu pesan tamu terbaru.

Riwayat disimpan di `whatsapp_conversations.history` secara terenkripsi. Setiap teks dipotong menjadi 300 karakter. Teks tamu yang memuat data pribadi diganti penanda `[pesan berisi data pribadi, tidak diteruskan]` sebelum disimpan, sehingga riwayat yang dikirim ke Gemini tidak pernah memuat isi tersebut. Perintah batal dan jeda lebih dari 24 jam menghapus riwayat bersama isian.

## 4. Jejak per pesan

Tabel `whatsapp_gemini_calls` menyimpan satu baris untuk setiap pesan yang memanggil Gemini atau ditahan penyaring: model, `modelVersion` dari respons, versi prompt dan kontrak fungsi, status, fungsi, argumen yang lolos validasi, jumlah request, token prompt, token keluaran, total token dan waktu dalam milidetik. Tabel ini tidak memuat teks tamu maupun balasan. `php artisan whatsapp:status` menampilkan ringkasannya pada kolom Gemini, dan `php artisan chatbot:chat -v` menampilkannya per giliran.

Jalankan migrasi berikut setelah migrasi Tahap 3:

```bash
php artisan migrate --path=database/migrations/2026_12_15_000003_add_gemini_context_and_traces.php
```

## 5. Evaluasi terhadap baseline

`php artisan chatbot:evaluate` menjalankan setiap kasus melalui Gemini dan [baseline kata kunci](../../app/Domain/WhatsApp/KeywordBaseline.php), lalu menulis laporan JSON. Laporan memuat ID kasus, harapan, prediksi, token dan waktu. Teks kasus tidak ikut disimpan.

```bash
# Validasi pengembangan dengan contoh sintetis di repo, tanpa kunci API
php artisan chatbot:evaluate --cases=docs/chatbot/data/contoh-evaluasi.jsonl --baseline-only --date="2026-12-12 09:00"

# Evaluasi akhir oleh penguji: berkas set independen tetap di luar repo
php artisan chatbot:evaluate --cases=D:/set-uji/dominic-independen-v1.jsonl --date="2026-12-12 09:00" --output=D:/set-uji/laporan-gemini.json
```

Format satu baris kasus:

```json
{"id": "F01", "kelompok": "faq", "tahap": "menu", "isian": {}, "konteks": [{"role": "tamu", "text": "…"}, {"role": "bot", "text": "…"}], "teks": "…", "harapan": {"fungsi": "faq", "argumen": {"topic": 2}}}
```

`harapan.fungsi` bernilai `faq`, `catalog`, `availability`, `admin`, `clarify`, atau `private` untuk teks yang harus ditahan penyaring. Argumen dinilai tepat bila setiap argumen yang diharapkan sama persis; argumen tambahan tidak dinilai. Pilihan `--sleep` (bawaan 4000 ms) memberi jeda antarpanggilan untuk batas free tier.

Ringkasan laporan memuat ketepatan fungsi, ketepatan fungsi dan argumen, recall admin, galat layanan, jumlah request, token total dan per kasus, serta waktu rata-rata dan p95. Ketepatan fakta FAQ dan kesalahan janji booking dinilai penguji dari jawaban yang dirender Laravel.

**Pemisahan hasil.** Berkas [contoh-evaluasi.jsonl](data/contoh-evaluasi.jsonl) berisi sepuluh kasus sintetis untuk validasi pengembangan. Set independen 48 FAQ dan skenario operasional dari Tahap 0 dipegang penguji di luar repo dan dijalankan setelah versi prompt dan kontrak fungsi dikunci. Laporan mencatat nama berkas dan SHA-256 kasus, sehingga hasil kedua set tidak tertukar. Kasus gagal yang dipakai untuk memperbaiki prompt menjadi uji regresi.

## 6. Pengujian

| Tes | Cakupan |
| --- | --- |
| [GeminiContextTest](../../tests/Feature/Chatbot/GeminiContextTest.php) | Jenis data pribadi yang ditahan (termasuk penulisan tidak lazim) dan pertanyaan mirip yang tetap diteruskan, riwayat dan keadaan dalam request, riwayat rusak, U10 (429, timeout, dua fungsi, fungsi booking, teks tanpa fungsi), U11 melalui worker (request Gemini, tabel jejak, riwayat terenkripsi), status WhatsApp, `chatbot:evaluate` dan baseline |
| [GeminiAssistantTest](../../tests/Feature/Chatbot/GeminiAssistantTest.php) | Kontrak request, argumen di luar kontrak, subtotal dari Laravel, penahanan data pribadi tanpa request |
| [ChatEngineTest](../../tests/Feature/Chatbot/ChatEngineTest.php) | Fungsi Gemini dijalankan mesin percakapan dan pesan berdata pribadi diarahkan ke admin |

## 7. Yang masih terbuka

- Penguji menjalankan set independen terhadap versi kandidat (`dm-context-v3` / `dm-tools-v1`) dan menyimpan laporannya bersama berkas kasus.
- Percakapan bebas dari ponsel menunggu pengiriman Meta (kode `130497`). (Uji langsung kunci API asli lewat `chatbot:chat -v` dan 10 contoh `contoh-evaluasi.jsonl` lewat `chatbot:evaluate` lulus 10/10 pada 15 Desember 2026.)
