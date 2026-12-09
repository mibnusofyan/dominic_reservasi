# Rencana Pengembangan API Mobile dan Refactor Aplikasi Flutter — Dominic Groups

> **Status:** Draf v0.1, hasil analisis kode; acuan sebelum Inkremen 0 dimulai
> **Tanggal:** 30 November 2026
> **Cakupan:**
> 1. API mobile baru di project ini (`dominic-reservasi`, Laravel 13, PHP 8.5) sebagai backend aplikasi.
> 2. Refactor aplikasi Flutter `dominic_app` dari kontrak API lama (v0.4) ke API baru.
>
> **Dasar analisis:** `dominic-reservasi` @ `b02c58d`; `dominic_app` @ `origin/main` `402d511` (PR #5 sudah di-merge);
> dokumen repo lama `Dominic web app/docs/mobile-api/` (RENCANA v0.2, KONTRAK v0.4) dan `docs/rewrite/`;
> `Tabel Rumusan Masalah.xlsx` proposal penelitian.

---

## 0. Ringkasan

- **Mengapa dibangun ulang.** API mobile lama (`app/Mobile` di repo lama, Laravel 10) membaca dan menulis skema lama
  (`reservasi`, `rooms_price`, `voucher`, dan lainnya). Project rewrite memakai skema baru dan mematikan API lama saat
  cutover (K-02 rewrite). Aplikasi Flutter sepenuhnya tersambung ke kontrak lama v0.4: katalog, akun, booking,
  pembayaran, dan voucher.
- **Pendekatan.** API mobile menjadi lapisan HTTP tipis di atas inti domain yang sama dengan situs (`app/Domain`):
  `AvailabilitySearch`, `Quoter`, `PlaceBooking`, `SettleBooking`, `Discounts`, `MemberUserProvider`, `GoogleSignIn`.
  Tidak ada aturan harga, stok, atau pembayaran yang ditulis ulang untuk mobile. Booking dari aplikasi masuk ke tabel
  `bookings` yang sama dengan `source = mobile`, sehingga tampil di panel admin, ekspor, email, undangan ulasan, dan
  hitungan tamu berulang tanpa kode tambahan. Ini sesuai prinsip "satu inti domain" di `RENCANA-REWRITE.md`.
- **Kontrak.** Prefix tetap `/api/mobile/v1`; API lama tidak pernah dipakai pengguna di produksi, jadi tidak ada klien
  yang harus dijaga. Konvensi v0.4 dipertahankan: amplop `{data, meta}`, error `{error: {code, message, fields}}`,
  `snake_case`, tanggal ISO, rupiah integer, `Idempotency-Key`. Dengan begitu `ApiClient`, peta error, mapper
  `JsonFields`, dan pola tes kontrak di Flutter tetap terpakai. Yang berubah adalah isi objek, mengikuti domain baru.
- **Perubahan terbesar bagi aplikasi:**
  1. Poin dan voucher tidak ada di sistem baru. Penggantinya kode promo (dimasukkan saat checkout) dan diskon tamu
     berulang (otomatis). Ini menyentuh RM1 proposal (§1.3, M-01).
  2. Extrabed dihargai dan distok per malam, bukan harga tanggal check-in yang ditagih sekali.
  3. Status booking menjadi `awaiting_payment`, `paid`, `completed`, `expired`, `failed`, `cancelled`; `checked_in`
     dan `under_review` hilang.
  4. Checkout butuh email terverifikasi, nama tamu, dan telepon minimal 11 digit. `quote_id` diganti
     `expected_amount`, seperti checkout situs.
  5. Metode bayar dipilih di halaman Doku (rekomendasi M-04), jadi daftar metode di aplikasi dihapus.
- **Keputusan:** 14 butir di §3, semuanya disetujui dosen pembimbing sesuai rekomendasi. M-01 dan M-02 mengubah
  rumusan masalah proposal (RM1 dan RM2, §1.3).
- **Tahapan:** metode *waterfall* proposal (§5). Komunikasi, perencanaan, dan pemodelan tertuang di §1–§4. Konstruksi
  dikerjakan dalam paket kerja bernama inkremen: 0 fondasi, 1 katalog, 2 akun, 3 booking dan pembayaran, 4 ulasan dan
  keanggotaan, lalu bagian awal Inkremen 5 (hapus akun dan persiapan rilis). Setiap paket ditutup dengan tes otomatis
  dan kasus uji black-box, dan black-box testing seluruh fitur di staging menutup tahap konstruksi. Sisa Inkremen 5
  adalah tahap penyerahan: APK diserahkan ke hotel, UAT, dan rilis.

---

## 1. Hasil analisis

### 1.1 Backend baru: `dominic-reservasi`

| Aspek | Kondisi | Implikasi untuk API mobile |
| --- | --- | --- |
| Stack | Laravel 13.17, PHP 8.5, MariaDB 11.8 (Docker lokal port 3311), Livewire 4, Pest 5, Larastan level 7, Pint. CI menjalankan `composer check` dan `composer audit` | Kode API melewati gerbang yang sama. Sanctum belum terpasang; `install:api` di framework ini memasang `laravel/sanctum:^4.0`. `firebase/php-jwt` sudah ada sebagai dependensi tidak langsung |
| Struktur | Inti domain di `app/Domain/{Hotel,Catalog,Inventory,Booking,Payment,Promotion,Member,Staff}`; HTTP situs di `app/Http`, panel admin di `app/Http/Admin` | API ditaruh sejajar panel admin: `app/Http/Api/Mobile`. Controller hanya menerjemahkan request ke kelas domain |
| Multitenant | `ResolveHotel` di grup `web` memilih hotel dari nama host; host tak dikenal dijawab 404 | Route API di luar grup `web`: hotel dipilih lewat `hotel_id`, bukan host. API bisa dilayani di host situs grup |
| Gambar | Spatie Media Library dengan turunan WebP `thumb` (640 px) dan `large` (1.920 px) yang dibuat antrean. URL disk `public` sengaja relatif (`/storage/...`) karena situs dilayani dari beberapa domain | API wajib membentuk URL absolut dari konfigurasi (`MOBILE_SITE_URL`, kelas `SiteUrl`), seperti `AssetUrl` modul lama. Koleksi: hotel `logo` dan `landing`; konten beranda `overview`; kamar `images`; fasilitas, paket, promo, event, dan foto galeri `image` |
| Katalog | `rooms` (kapasitas, `bed_type` double/twin/single, sarapan, wifi, merokok, `allows_extrabed`, `base_price`, urutan, aktif), `room_types`, `facilities`/`packages`/`promos` (nama, deskripsi, satu gambar), `events` (judul, isi, tanggal), galeri dua tingkat, `hotel_contents` dua bahasa (JSON `id`/`en`) | Pembagian area kamar (building/cottage) sudah dihapus. Promo (konten) kini punya tabel dan halaman |
| Stok dan harga | `room_rates` dan `extrabed_rates` per malam (harga + jatah). Terjual = jumlah `booking_nights` milik booking `pending` atau `paid` (`SoldRooms`). Status `rate_not_set`, `sold_out`, `too_small`, `available`. Extrabed: jumlah × jumlah harga semua malam, stok per malam | Ketersediaan dan quote API memanggil kelas yang sama dengan halaman cari dan checkout situs |
| Booking | `Quoter::quote` dan `lockAndQuote`. `PlaceBooking::place` menulis booking, kamar, malam, potongan, dan tagihan dalam satu transaksi READ COMMITTED dengan urutan kunci tetap, menolak bila tagihan berbeda dari `expected_amount` (`PriceChanged`), membuat halaman Doku sesudah commit, dan menandai gagal bila Doku gagal. `source` di-hardcode `Web`. Kode booking acak, misalnya `DM-7K3QXM` | Perlu perubahan kecil: `source` dari `BookingRequest` (§4.1.3) |
| Pembayaran | `PaymentGateway` (`doku`, `fake`). Doku Checkout dengan `callback_url` = halaman status booking di situs hotel. Notifikasi bertanda tangan di `/payments/doku/notification` masuk ke `SettleBooking`. `payments:reconcile` tiap 5 menit, `bookings:expire` tiap menit (dengan cek status terakhir). Akun Doku per hotel atau untuk semua hotel (biaya admin, batas bayar) | Booking aplikasi ikut alur notifikasi dan jadwal yang sama; tidak perlu rekonsiliasi khusus mobile seperti di modul lama. Yang perlu diubah hanya alamat kembali setelah bayar untuk booking aplikasi |
| Potongan | `Discounts`: kode promo (nominal atau persen, batas potongan, minimum belanja, periode, kuota, batas per member, satu hotel atau semua) atau diskon tamu berulang (`loyalty_tiers`, dari jumlah menginap lunas). Yang lebih besar dipakai, tidak digabung. Poin dan voucher sudah dihapus (K-05 rewrite) | Endpoint voucher dan poin lama tidak punya padanan (M-01) |
| Member | Password bcrypt; MD5 lama di `legacy_password` diterima lalu di-hash ulang saat login pertama (`MemberUserProvider`). Member impor yang punya email dianggap terverifikasi. Ada `country_id` dan `accepts_marketing`. Daftar: akun dibuat lalu tautan verifikasi dikirim, jawaban sama untuk email baru dan terdaftar, dilindungi Turnstile. Lupa password: tautan broker. Login Google: Socialite + `GoogleSignIn` | Login API memakai provider yang sama. Verifikasi dan reset di aplikasi memakai kode 6 digit (M-05, M-06), karena tautan web membuka browser, bukan aplikasi |
| Checkout situs | Wajib email terverifikasi, `guest_name`, dan telepon minimal 11 digit. Penjemputan hanya bila `hotels.offers_pickup`. Telepon disalin ke profil yang masih kosong | Aturan yang sama dipakai API |
| Ulasan | Satu per booking lunas yang tanggal check-out-nya sudah lewat. Undangan lewat email bertanda tangan (`reviews:invite`). Moderasi `pending`/`published`/`hidden`, dengan balasan hotel | Aplikasi bisa menulis ulasan dari riwayat booking (M-12) |
| Email | Notifikasi booking dan akun lewat antrean (`QUEUE_CONNECTION=database`) | Kode verifikasi butuh pekerja antrean yang berjalan |
| Pengecualian | `shouldRenderJsonWhen` untuk `api/*` memakai format JSON bawaan Laravel (`message`, `errors`) | Perlu renderer khusus `api/mobile/*` agar formatnya sesuai kontrak |
| Staging | Host hotel di bawah satu induk staging (contoh di `hotels:staging-domains`: `dominicgroups.satriatech.com`). Kata sandi situs (HTTP Basic) hanya untuk grup `web` | Header Basic bentrok dengan `Authorization: Bearer`; API staging dilindungi kunci akses sendiri (M-10) |
| Batas booking | `config/booking.php`: 7 malam, 5 kamar, 10 tamu, 5 extrabed, catatan 500 karakter | API lama memakai 14 malam dan 30 tamu. Aplikasi membaca batas dari `GET /config` |

### 1.2 Aplikasi Flutter: `dominic_app`

| Aspek | Kondisi |
| --- | --- |
| Toolchain | Flutter 3.35.6, Dart 3.9.2; `http`, `flutter_secure_storage`, `google_sign_in` 7, `url_launcher`, `cached_network_image`, `flutter_markdown_plus` |
| Arsitektur | `lib/domain` (model, antarmuka repository, `AppFailure`) bebas Flutter dan dijaga `tool/check_domain_boundaries.dart`. `lib/data`: `ApiClient`, mapper `JsonFields`, repository API dan demo, `SecureSessionStore`, Google ID token, peluncur halaman bayar. `lib/presentation`: atoms/molecules/organisms, halaman, state. Tanpa pustaka state management: `InheritedWidget` (`AccountScope`, `BookingScope`, `CatalogScope`) dan `ValueNotifier` (`DemoAppState`). Navigator bernama (`AppRoutes`, 32 route) dan tab shell `MainTabPage` |
| Ukuran | ±19.200 baris di `lib/`, ±11.100 baris tes dan tooling |
| Status integrasi | Ketiga fase API lama tersambung (PR #3, #4, #5). Menurut `docs/FLUTTER_API_BOOKING.md`: 397 tes lulus, 34 contoh JSON kontrak disalin dari Laravel, polling status bayar (`PaymentStatusWatcher`), dan satu `Idempotency-Key` per pesanan. Halaman Doku belum pernah terbuka (kredensial sandbox tidak ada), kembali otomatis dari Doku belum ada, dan alur booking belum diuji di HP |
| Mode demo | Setiap fitur punya implementasi demo (`demo_*_repositories.dart`, `data/dummy/*`) yang meniru aturan server |
| Keterikatan ke kontrak lama | Voucher dan poin muncul di 32 berkas `lib/`, OTP registrasi di 8, metode bayar di 16 |
| Kondisi repo lokal | Branch aktif `api-booking-2026-10-26`; `main` lokal tertinggal dari `origin/main`; ada perubahan dokumen yang belum di-commit dan worktree sisa `.claude/worktrees/keen-zhukovsky-2267eb` |
| Distribusi | ID paket `app.dominic.demo` (APK demo/internal) |

### 1.3 Kaitan dengan proposal penelitian

Judul: *Pengembangan Aplikasi Mobile Reservasi Hotel Terintegrasi dengan Sistem Web Menggunakan Metode Waterfall (Studi
Kasus: Hotel Dominic Purwokerto)*. Metode berganti dari model inkremental ke *waterfall* atas saran dosen pembimbing
pada 2 Desember 2026.

| Rumusan masalah | Pengaruh perubahan backend |
| --- | --- |
| RM1: aplikasi dengan informasi hotel dan kamar, ketersediaan, pemesanan dan pembayaran daring, serta pengelolaan akun, **poin, dan voucher** anggota | Sistem web baru tidak lagi punya poin dan voucher. Bila aplikasi tetap memakainya, aplikasi dan web tidak konsisten, yang bertentangan dengan RM2. Padanannya kode promo dan diskon tamu berulang (M-01) |
| RM2: integrasi agar harga, ketersediaan, akun, dan data pemesanan konsisten **tanpa mengubah kode dan skema basis data lama** | Konsistensi justru lebih kuat karena aturannya dipakai bersama. Namun API baru memerlukan beberapa perubahan kecil pada kode sistem baru dan menambah tabel (M-02, §4.1.3) |
| RM3: black-box testing dan UAT | Tidak berubah. Setiap inkremen menghasilkan kasus uji black-box; UAT di staging pada Inkremen 5 (§6) |

Per 8 Desember 2026 proposal sudah memakai rumusan baru. RM1 berakhir "... serta pengelolaan akun, kode promo, dan
diskon tamu berulang anggota?" (M-01). RM2 menjadi "... melalui API yang memakai inti domain yang sama dengan situs web,
agar harga, ketersediaan kamar, akun anggota, dan data pemesanan tetap konsisten tanpa menduplikasi aturan bisnis dan
tanpa mengubah tabel inti?" (M-02).

BAB III memakai lima tahap *waterfall* Pressman: komunikasi, perencanaan, pemodelan, konstruksi, dan penyerahan.
Pemetaannya ke dokumen ini ada di §5; penomoran inkremen tidak diubah.

---

## 2. Selisih kontrak lama (v0.4) dengan sistem baru

| Area | API lama v0.4 | Sistem baru dan kontrak baru | Dampak di Flutter |
| --- | --- | --- | --- |
| Hotel | `alias`; gambar dari folder thumbnail; `website_url`, `instagram_url` | `code`; gambar `{thumb, large}` dari media library; `social_links` (facebook, instagram, twitter, youtube); WhatsApp dari `mobile_phone`; `offers_pickup` baru | `Hotel`, `HotelContact` disesuaikan |
| Kamar | `category` building/cottage; `bed` dari `["Double"]` | `category` dihapus; `bed_type` `double` atau `twin`; `allows_extrabed`; `images` `{thumb, large}` | `HotelRoom` tanpa `category` |
| Ketersediaan | 1–14 malam, tamu ≤ 30, tiga status, `fits_guests` | Batas dari `config/booking.php`; status ditambah `too_small`; urutan `recommended`, `price_asc`, `price_desc` seperti situs | `AvailabilityStatus.tooSmall`; validasi `StayQuery` dari `GET /config` |
| Extrabed | Harga tanggal check-in, ditagih sekali; `?check_in` | Harga dan stok per malam; `?check_in&check_out` menjawab harga per malam, harga per unit (jumlah semua malam), dan `max_qty` | `ExtrabedOffer` per masa menginap |
| Ulasan | Status `aktif`; tanpa balasan | `published`; `reply` dan `replied_at`; nama pengulas dari `Member::publicName()` | `Review` mendapat balasan hotel |
| Promo (konten) | Ditunda | `GET /promos` | Layar Promo, pengganti menu Voucher |
| Token | Tabel modul `mobile_access_tokens` | Sanctum `personal_access_tokens`, satu token per perangkat (M-08) | Tidak ada; token tetap string Bearer |
| Password | Ditulis MD5 | Ditulis bcrypt; MD5 lama diterima sekali lalu di-hash ulang | Tidak ada |
| Registrasi | `name`; member dibuat setelah OTP; 422 bila email terdaftar | `first_name`, `last_name`, `country_id` (bawaan Indonesia), persetujuan kebijakan privasi, `accepts_marketing`; jawaban 202 selalu sama agar email tidak bisa ditebak (M-05) | Form Register bertambah isian; alur OTP tetap |
| Ganti password | `PASSWORD_NOT_SET` untuk akun Google | Akun tanpa password boleh membuat password pertama, seperti profil situs | Change Password tidak lagi mengarah ke lupa password |
| Profil | Nama, telepon, `points` | Ditambah negara, `accepts_marketing`, `email_verified`; poin dihapus; `GET /me/loyalty` baru | `UserProfile` tanpa poin; kartu tamu berulang |
| Quote | `quote_id` disimpan 10 menit; `member_voucher_id` | Tanpa penyimpanan; `promo_code`; jawaban memuat potongan terpilih (kode promo atau tamu berulang), hasil pemeriksaan kode promo, harga per malam kamar dan extrabed, biaya admin, dan tagihan | `OrderDraft` menyimpan kode promo, bukan voucher |
| Booking | `quote_id`, `payment_method`, `pickup`, `note`; syarat profil (`PROFILE_INCOMPLETE`) | Parameter masa menginap + `expected_amount`, `guest_name`, `phone`, `pickup_point` (hanya hotel yang menyediakan), `special_request`; `EMAIL_NOT_VERIFIED`; `Idempotency-Key` tetap | `BookingRequest` dibentuk dari draft dan quote |
| Status | `awaiting_payment`, `expired`, `paid`, `checked_in`, `completed`, `under_review`, `failed` | `awaiting_payment`, `paid`, `completed` (lunas dan check-out sudah lewat), `expired`, `failed`, `cancelled` (dibatalkan hotel); penanda pembayaran yang masuk setelah tagihan ditutup | Enum `BookingStatus` diganti |
| Pembayaran | `GET /payment-methods`, metode dipilih di aplikasi; halaman kembali `/mobile/return?code=` | Metode dipilih di halaman Doku (M-04); halaman kembali `/mobile/return/{code}` dengan tombol ke skema aplikasi (M-09) | Daftar metode dan logo dihapus; deep link ditambah |
| Status bayar | Modul bertanya ke Doku dan menyelesaikan booking sendiri | Notifikasi Doku bersama situs; `payment-status` membaca database dan bertanya ke Doku bila perlu | Polling tetap |
| Invoice | Tidak ada | `GET /me/bookings/{code}/invoice` (PDF yang sama dengan situs) | Tombol unduh invoice |
| Voucher dan poin | `GET /vouchers`, klaim, `GET /me/vouchers`, `GET /me/points` | Dihapus | Halaman voucher dan poin dihapus |

---

## 3. Keputusan

Seluruh rekomendasi di bawah disetujui dosen pembimbing (dicatat 30 November 2026) dan menjadi keputusan yang berlaku.

| ID | Keputusan | Rekomendasi | Alasan dan dampak |
| --- | --- | --- | --- |
| **M-01** | Poin dan voucher di aplikasi | Ikuti sistem baru: kode promo saat checkout dan diskon tamu berulang otomatis. RM1 menjadi "... pengelolaan akun, kode promo, dan diskon tamu berulang anggota" | Poin dan voucher sudah dihapus hotel (K-05 rewrite). Menghidupkannya hanya untuk aplikasi membuat dua sistem loyalitas yang tidak konsisten (RM2). Disetujui pembimbing |
| **M-02** | Prinsip integrasi (RM2) | "API di atas inti domain yang sama, tanpa menduplikasi aturan bisnis dan tanpa mengubah tabel inti; hanya menambah tabel milik API dan perubahan kecil yang bawaannya tidak mengubah perilaku situs" | Rumusan lama ditulis untuk sistem lama. Daftar perubahannya tertutup (§4.1.3) dan dibuktikan dengan seluruh tes situs tetap lulus. Disetujui pembimbing |
| M-03 | Hotel yang tampil di aplikasi | Semua hotel aktif, sama dengan pencarian situs; bisa dibatasi lewat `MOBILE_HOTELS` (kode hotel) | Studi kasus tetap Hotel Dominic Purwokerto; UAT bisa dibatasi ke DM bila pembimbing menghendaki |
| M-04 | Metode bayar | Dipilih di halaman Doku Checkout; aplikasi hanya membuka halaman bayar | Sama dengan situs, tanpa risiko memilih metode yang tidak aktif di akun merchant. Pilihan metode di aplikasi (`payment_method_types`) bisa ditambah kelak |
| M-05 | Verifikasi email saat daftar | Kode 6 digit lewat email, memakai layar OTP yang ada. Semantik mengikuti situs: email baru → akun dibuat dan kode dikirim; email terdaftar dan terverifikasi → email "sudah terdaftar"; belum terverifikasi → kode dikirim ulang. Jawaban selalu 202. Password dari pendaftaran yang kodenya dibuktikan yang berlaku | Prinsipnya sama dengan `GoogleSignIn`: password yang belum terbukti milik pemilik email tidak dipertahankan |
| M-06 | Lupa password | Kode 6 digit lewat email (layar Input Reset yang ada), berlaku 30 menit, maksimal 5 percobaan; semua token member dicabut | Tautan broker tetap dipakai situs |
| M-07 | Mode demo Flutter | Dihentikan. Repository demo dan `data/dummy` dihapus per inkremen. Untuk tampilan tanpa server dipakai `FixtureHttpClient` yang menjawab dari contoh JSON kontrak | Mencegah aturan bisnis tertulis tiga kali: server, aplikasi, dan demo |
| M-08 | Token | Laravel Sanctum: guard `mobile` dengan provider `members`, nama token = `device_id`, satu token per perangkat, berlaku 30 hari, ditolak bila 14 hari tidak dipakai (lewat `Sanctum::authenticateAccessTokensUsing`) | Masalah guard Sanctum di sistem lama (KA4 lama) tidak ada di project baru. Paket resmi, dan sesuai rujukan [11] proposal (Laravel, Sanctum, Flutter, `flutter_secure_storage`) |
| M-09 | Kembali ke aplikasi setelah bayar | Halaman `/mobile/return/{code}` dengan tombol ke `dominic://bookings/{code}`; status tetap dipastikan lewat polling | Android App Links (perlu `assetlinks.json` di domain) bisa ditambah kelak |
| M-10 | Akses API di staging | API dikecualikan dari kata sandi situs, tetapi di luar produksi wajib header `X-Api-Key` (`MOBILE_API_ACCESS_KEY`) | Staging memuat salinan data produksi; HTTP Basic tidak bisa dipakai bersama token Bearer |
| M-11 | Hapus akun dari aplikasi | Wajib sebelum rilis Play Store. Usulan: `DELETE /me` menghapus lunak member dan mencabut tokennya; booking tetap disimpan. Aturan retensi diputuskan hotel | Kebijakan Google Play untuk aplikasi yang bisa membuat akun |
| M-12 | Ulasan dari aplikasi | Ya, untuk booking lunas yang check-out-nya sudah lewat; tetap dimoderasi staf | Melengkapi riwayat booking dengan aturan yang sama dengan formulir situs |
| M-13 | Notifikasi push | Di luar cakupan v1. Layar Notifikasi disembunyikan; pemberitahuan tetap lewat email situs | FCM butuh project Firebase milik hotel; bisa menjadi pekerjaan lanjutan |
| M-14 | Identitas rilis | ID paket produksi (misalnya `com.dominicgroups.app`), kunci rilis baru, client OAuth Android di project Google Cloud hotel | `app.dominic.demo` hanya untuk APK demo |

---

## 4. Arsitektur target

### 4.1 Backend

#### 4.1.1 Letak kode

```
app/Http/Api/Mobile/
  Controllers/   Health, Config, Hotel, Room, Availability, Catalog (paket, promo, event), Auth, Register,
                 Password, Profile, EmailVerification, Country, Booking, PaymentReturn, Review, AccountDeletion,
                 AccountDeletionPage (halaman web hapus akun)
  Requests/      satu FormRequest per endpoint yang menerima input (akun di Requests/Account/)
  Resources/     Hotel, Room, Content (paket, promo, acara, ulasan, extrabed), Member (Member, AuthSession,
                 PendingCode, Loyalty), Quote, Booking, BookingDetail
  Middleware/    EnsureMobileApiEnabled, RequireApiAccessKey, SetApiLocale, PreventCaching, Idempotent
  Support/       ApiResponse, ApiError, ErrorCode, ApiExceptions (renderer), SiteUrl, HotelScope, DeviceTokens,
                 AccountErrors
app/Domain/Member/                      MemberAuthCodes, MemberAuthCode, AuthCodePurpose (kode daftar, reset,
                                        verifikasi email, dan hapus akun); GoogleIdToken (verifikasi ID token);
                                        MemberDeletion (hapus akun, M-11)
app/Notifications/MemberEmailCode.php   email kode dua bahasa lewat antrean
app/Notifications/MemberAccountDeleted.php  pemberitahuan ke email lama setelah akun dihapus
config/mobile.php
routes/mobile.php                       prefix api/mobile/v1, nama route mobile.*
database/migrations/                    personal_access_tokens, member_auth_codes, api_idempotency_keys
tests/Feature/Api/Mobile/               tes per endpoint dan ContractTest
tests/Fixtures/api/mobile/v1/*.json     contoh kontrak, disalin ke Flutter
docs/mobile/KONTRAK-API.md              rincian field, ditulis per inkremen
```

Validasi mengikuti form situs: pola telepon `Member::PHONE_PATTERN`, minimal 11 digit untuk booking, batas
`config/booking.php`, dan panjang kolom yang sama.

#### 4.1.2 Konvensi

- Respons, tipe nilai, dan pola error mengikuti KONTRAK v0.4 §1, yang sudah dipakai `ApiClient` Flutter. Endpoint
  ber-token mengirim `Cache-Control: no-store`.
- `Accept-Language` (`id` atau `en`) memilih bahasa teks dua bahasa (`Translatable::translated`) dan pesan validasi.
- Pemetaan error: `ValidationException` → 422 `VALIDATION_FAILED` dengan `fields`; token tidak sah → 401
  `UNAUTHENTICATED`; data tidak ada atau di luar cakupan hotel → 404 `NOT_FOUND`; metode salah → 405; batas permintaan
  → 429 `RATE_LIMITED` dengan `Retry-After`; API nonaktif → 503 `MOBILE_API_DISABLED`; pemeliharaan → 503
  `SERVICE_UNAVAILABLE`; selebihnya 500 tanpa detail. Path tak dikenal dan metode yang salah di bawah `/api/mobile`
  dijawab renderer yang sama, jadi tidak perlu route fallback.
- Pembatas permintaan: `mobile-read` 120/menit/IP (longgar karena banyak ponsel bisa berbagi satu IP operator, CGNAT); `mobile-auth` 5/menit per email dan IP, 20/jam/IP; `mobile-code`
  5/jam per email dengan jeda kirim ulang 60 detik; `mobile-booking` 10/jam/member; `mobile-payment-status`
  20/menit/member. IP dibaca lewat proxy tepercaya yang sudah diatur (Cloudflare).
- `MOBILE_API_ENABLED=false` membuat semua endpoint menjawab 503. Bawaan di produksi sampai aplikasi dirilis.

#### 4.1.3 Perubahan pada kode yang sudah ada (daftar tertutup, M-02)

| # | Berkas | Perubahan | Pengaman |
| --- | --- | --- | --- |
| 1 | `bootstrap/app.php` | Daftarkan `routes/mobile.php` dengan grup middleware `mobile` (di luar grup `web`), halaman HTML booking aplikasi di `routes/mobile-pages.php` (`/mobile/return/{code}`, invoice bertanda tangan, dan halaman bayar tiruan), dan renderer error untuk `api/mobile/*` | Seluruh tes situs dan panel admin tetap lulus; tes bahwa error di luar `api/mobile` tidak berubah |
| 2 | `config/auth.php`, `config/sanctum.php` | Guard `mobile` (driver `sanctum`, provider `members`); `sanctum.guard` kosong (tanpa sesi); masa berlaku 30 hari diatur per token (`expires_at`) saat token dibuat | Guard `member` dan `staff` tidak berubah |
| 3 | `App\Domain\Member\Member` | `use HasApiTokens` | — |
| 4 | `BookingRequest`, `PlaceBooking` | Properti `source` dengan bawaan `BookingSource::Web`, dipakai saat menulis booking | Booking situs tetap `web`; tes yang ada tetap lulus |
| 5 | `DokuGateway`, `FakePaymentGateway` | `callback_url` booking `mobile` menuju `/mobile/return/{code}`. Pembayaran tiruan booking `mobile` lewat alamat bertanda tangan tanpa sesi (hanya lokal dan tes) | Tes Doku yang ada tetap lulus |
| 6 | `routes/console.php` | Jadwal `sanctum:prune-expired` dan pembersihan kode kedaluwarsa serta kunci idempoten | — |
| 7 | `App\Providers\AppServiceProvider` | Pembatas permintaan `mobile-*` (`RateLimiter::for`, §4.1.2) dan penolakan token yang 14 hari tidak dipakai (`Sanctum::authenticateAccessTokensUsing`, M-08) | Pembatas situs tidak berubah; Sanctum hanya dipakai guard `mobile` |
| 8 | `resources/views/admin/bookings/show.blade.php` | Formulir Batalkan booking tidak menawarkan email pemberitahuan bila akun member tamu sudah dihapus (M-11), dan menampilkan catatan sebagai gantinya. Ditambahkan atas persetujuan pengguna pada 9 Desember 2026 | Booking member lain tetap menawarkan email; tes di `CancelBookingTest` |

Tabel baru: `personal_access_tokens` (Sanctum), `member_auth_codes`, `api_idempotency_keys`. Tabel inti (`members`,
`bookings`, `payments`, `rooms`, dan lainnya) tidak diubah.

Di luar kode aplikasi, berkas pendukung yang ikut berubah: `composer.json` dan `composer.lock` (Sanctum, dan
`firebase/php-jwt` yang sebelumnya hanya terpasang lewat Socialite), `.env.example` dan `phpunit.xml` (pengaturan
`MOBILE_*`), `tests/Pest.php` (bantuan tes API), dan `README.md`.

#### 4.1.4 Alur yang dipakai ulang

- **Ketersediaan:** `RoomListing::searchable` → `AvailabilitySearch::forRooms` → `SearchOrder::apply`.
- **Quote:** `Quoter::quote(room, stay, extrabeds, member, promo_code)`. Jawaban memuat `Quote::problem()`, hasil
  `PromoCheck`, `LoyaltyCheck`, dan potongan terpilih (`Discounts::choose`), jadi aplikasi bisa menjelaskan mengapa
  kode promo ditolak atau mengapa diskon tamu berulang yang dipakai.
- **Booking:** `PlaceBooking::place(member, new BookingRequest(..., source: BookingSource::Mobile))`.
  - `PriceChanged` → 409 `PRICE_CHANGED` dengan quote baru di `error.quote`.
  - `BookingUnavailable` → 409 `ROOM_UNAVAILABLE` (dengan `availability_status`) atau `EXTRABED_UNAVAILABLE`, atau 422
    `PROMO_CODE_REJECTED` dengan alasan dari `PromoCheck::$problem` (`not_found`, `wrong_hotel`, `not_started`, `ended`,
    `min_spend`, `too_large`, `quota_reached`, `already_used`).
  - `PaymentUnavailable` → 502 `PAYMENT_PROVIDER_UNAVAILABLE`, atau 503 bila akun pembayaran belum diatur.
  - Email belum terverifikasi → 403 `EMAIL_NOT_VERIFIED`. Telepon disalin ke profil yang kosong, seperti
    `CheckoutController`.
- **Status bayar:** baca `bookings.status`. Bila masih `pending`, tagihan berumur minimal 60 detik (anjuran Doku), dan
  belum ditanyakan dalam 15 detik terakhir (kunci cache per tagihan), panggil `DokuPayments::check`.
- **Login email:** provider `members` (`retrieveByCredentials`, `validateCredentials`, `rehashPasswordIfRequired`).
- **Login Google:** ID token diverifikasi dengan kunci publik Google (`firebase/php-jwt`; `aud` = client ID Web hotel,
  `iss`, `exp`, `email_verified`), dibentuk menjadi pengguna Socialite, lalu `GoogleSignIn::resolve` dipakai apa adanya.
- **Tamu berulang:** `Discounts::paidStays()` dan `LoyaltyTier` yang aktif.
- **Ulasan:** `Booking::isReviewable()` dan pembuatan `Review` berstatus `pending`, seperti `ReviewController`.

Dari modul lama (`Dominic web app/app/Mobile`) yang layak diadaptasi: `ErrorCode`, `ApiResponse`, `ExceptionRenderer`,
`RouteFallbackController`, `IdempotencyGuard`, `GoogleIdTokenVerifier`, `AuthCodeService` dan `AuthCodeMail`,
`PaymentReturnController`, `AssetUrl`, dan pola `ContractTest`. Yang **tidak** dibawa: `PricingService`,
`BookingService`, `BookingReleaser`, `PaymentStatusService`, `ReconcileBookingsCommand`, `VoucherService`,
`LegacyPassword`, dan `QuoteStore`, karena perannya sudah dipegang inti domain baru.

#### 4.1.5 Daftar endpoint

| Metode dan path | Auth | Inkremen | Catatan |
| --- | --- | --- | --- |
| `GET /health` | — | 0 | Status dan waktu server |
| `GET /config` | — | 0 | Batas booking dari `config/booking.php`, bahasa, alamat kebijakan privasi |
| `GET /hotels`, `GET /hotels/{id}` | — | 1 | Profil, konten dua bahasa, fasilitas, kontak, `offers_pickup`, rating |
| `GET /hotels/{id}/gallery` | — | 1 | Kategori utama dan subkategori, foto `{thumb, large}` |
| `GET /hotels/{id}/reviews` | — | 1 | Ulasan `published` dengan balasan, ringkasan rating, berhalaman |
| `GET /hotels/{id}/extrabed?check_in&check_out` | — | 1 | Harga per malam, harga per unit, `max_qty` |
| `GET /rooms?hotel_id`, `GET /rooms/{id}` | — | 1 | Harga malam ini atau harga normal |
| `GET /availability?hotel_id&check_in&check_out&rooms&guests&sort` | — | 1 | Status, sisa, subtotal, rata-rata per malam, harga normal |
| `GET /packages`, `/packages/{id}`, `GET /promos`, `/promos/{id}`, `GET /events`, `/events/{id}` | — | 1 | Konten hotel |
| `POST /auth/login`, `POST /auth/google` | — | 2 | Dengan `device_id` → AuthSession |
| `POST /auth/register`, `/auth/register/verify`, `/auth/register/resend` | — | 2 | M-05 |
| `POST /auth/forgot-password`, `/auth/reset-password` | — | 2 | M-06 |
| `GET /countries` | — | 2 | Untuk Register dan Edit Profile |
| `POST /auth/logout` | token | 2 | Mencabut token perangkat ini |
| `GET /me`, `PATCH /me` | token | 2 | Nama, telepon, negara, `accepts_marketing`; email hanya dibaca |
| `PUT /me/password` | token | 2 | Ganti password, atau buat password pertama; token perangkat lain dicabut |
| `POST /me/email/verification`, `POST /me/email/verify` | token | 2 | Untuk member situs yang belum memverifikasi email |
| `GET /me/loyalty` | token | 2 | Jumlah menginap lunas, tingkat sekarang dan berikutnya |
| `POST /bookings/quote` | token | 3 | 200 Quote |
| `POST /bookings` | token | 3 | `Idempotency-Key`; 201 BookingDetail dengan `payment_url` |
| `GET /me/bookings`, `GET /me/bookings/{code}` | token | 3 | Semua booking member (situs, aplikasi, impor) beserta `source` |
| `GET /me/bookings/{code}/payment-status` | token | 3 | §4.1.4 |
| `GET /me/bookings/{code}/invoice` | token | 3 | PDF, hanya booking lunas |
| `GET /mobile/return/{code}` | — | 3 | Halaman HTML di luar prefix; tidak membaca data |
| `POST /me/bookings/{code}/review` | token | 4 | M-12 |
| `POST /me/deletion-code` | token | 5 | Kode email untuk akun tanpa password (M-11) |
| `DELETE /me` | token | 5 | Password atau kode; profil dianonimkan, booking disimpan; 409 bila ada booking aktif (M-11) |
| `GET`, `POST /mobile/delete-account`, `POST /mobile/delete-account/confirm` | — | 5 | Halaman HTML hapus akun tanpa aplikasi, alamat untuk Play Console (M-11) |

Rincian field setiap objek ditulis di `docs/mobile/KONTRAK-API.md` pada awal inkremen yang memakainya, lalu dikunci
dengan contoh JSON.

#### 4.1.6 Pemetaan status booking

| `bookings.status` | Syarat tambahan | `status` di API |
| --- | --- | --- |
| `pending` | Sekarang sebelum `expires_at` | `awaiting_payment` |
| `pending` | `expires_at` sudah lewat, sebelum `bookings:expire` berjalan | `expired` |
| `paid` | Tanggal check-out hari ini atau sesudahnya | `paid` |
| `paid` | Tanggal check-out sudah lewat | `completed` (bisa diulas bila belum ada ulasan) |
| `expired`, `failed`, `cancelled` | — | Sama |

Pembayaran yang diterima Doku setelah tagihan ditutup (`SettleBooking::unsettled`) tidak mengubah status, tetapi
ditandai di detail booking agar aplikasi meminta tamu menghubungi hotel.

### 4.2 Flutter

- **Arsitektur dipertahankan:** lapisan domain/data/presentation, antarmuka repository, scope `InheritedWidget`,
  Navigator bernama. Tidak ada pustaka state management baru; yang berubah isi model, mapper, repository, dan layar.
- **Sesi:** repository demo dan `data/dummy` dihapus per inkremen (M-07). Demo katalog baru dihapus di Inkremen 3 bersama
  demo booking, karena demo booking memesan kamar demo itu; sampai saat itu demo katalog menjawab dengan aturan kontrak.
  `DemoAppState` diganti nama menjadi `SessionState` (token, profil, bahasa) setelah demo terakhir dihapus di Inkremen 3,
  supaya berkas yang sama tidak diubah dua kali. `FixtureHttpClient` tidak dibuat: tes widget memakai repository palsu
  dan contoh kontrak, dan pengembangan tampilan memakai server lokal (`env/dev.json`).
- **Lingkungan:** `--dart-define-from-file=env/<dev|staging|prod>.json` berisi `API_BASE_URL`, `API_ACCESS_KEY`
  (staging), dan `GOOGLE_SERVER_CLIENT_ID`.
- **Kontrak:** contoh JSON disalin dari `dominic-reservasi/tests/Fixtures/api/mobile/v1/` ke `test/fixtures/api/` dengan
  skrip `tool/sync_contract_fixtures.ps1`. Setiap perubahan kontrak memperbarui kedua repo bersamaan.
- **Deep link:** paket `app_links` dan intent filter skema `dominic` untuk `dominic://bookings/{code}` (M-09).

| Area | Perubahan | Inkremen |
| --- | --- | --- |
| `ApiClient`, `AppFailure` | Header `X-Api-Key` opsional; kode error baru (`EMAIL_NOT_VERIFIED`, `PROMO_CODE_REJECTED`, `EXTRABED_NOT_ALLOWED`); kode voucher, poin, dan `QUOTE_EXPIRED` dihapus | 0–3 |
| `Hotel`, `HotelProfile`, `HotelContact` | `code`, gambar `{thumb, large}`, tautan media sosial, WhatsApp, `offersPickup` | 1 |
| `HotelRoom`, `RoomAvailability`, `StayQuery` | Tanpa `category`; jenis tempat tidur; `AvailabilityStatus.tooSmall`; batas dari `GET /config` | 1 |
| `ExtrabedOffer` | Per masa menginap: harga per malam, harga per unit, `maxQty` | 1 |
| `Review` | Balasan hotel dan tanggalnya | 1 |
| Layar Promo | Daftar promo hotel, menggantikan menu Voucher di Home | 1 |
| `UserProfile`, `LoyaltyStatus` | Poin dihapus; negara, `acceptsMarketing`, `emailVerified`; kartu tamu berulang di Profile | 2 |
| Register, OTP | Nama depan dan belakang, negara (bawaan Indonesia), persetujuan kebijakan privasi, opsi email promosi; alur OTP tetap | 2 |
| Change Password, Edit Profile | Buat password pertama untuk akun Google; pilihan negara | 2 |
| `OrderDraft`, `Quote`, Checkout | Isian kode promo; potongan dari server beserta alasan kode ditolak; nama tamu dan telepon (terisi dari profil); penjemputan hanya bila hotel menyediakan; extrabed per malam | 3 |
| Payment, Order Confirmation | Tanpa daftar metode: ringkasan, hitung mundur, tombol "Bayar" membuka `payment_url`; `PaymentStatusWatcher` tetap; deep link kembali | 3 |
| `BookingStatus`, Booking, Booking Detail | Enum baru (§4.1.6), label potongan, unduh invoice, status `cancelled` | 3 |
| Dihapus | Voucher (model, mapper, halaman, `voucher_add`), metode bayar (model, widget, logo), poin, repository demo | 1–3 |
| Ulasan | Formulir ulasan dari Booking Detail; ulasan sendiri dan balasan hotel | 4 |
| Notifikasi, hapus akun | Layar Notifikasi disembunyikan (M-13); menu Hapus Akun (M-11) | 4–5 |

---

## 5. Tahapan pengerjaan (metode waterfall)

Proposal memakai metode *waterfall* dengan lima tahap Pressman (BAB III §3.3.3–§3.3.7). Pemetaannya ke dokumen ini:

| Tahap (BAB III) | Di dokumen ini |
| --- | --- |
| Komunikasi | Kebutuhan dari analisis situs, panel admin, dan kode sistem baru (§1–§2); keputusan M-01 sampai M-14 (§3) |
| Perencanaan | Paket kerja dan ketergantungannya (§5), lingkungan (§7), dan risiko (§8) |
| Pemodelan | Arsitektur, daftar endpoint, dan perubahan layar (§4); rincian field di `KONTRAK-API.md` |
| Konstruksi | Inkremen 0–4 dan bagian awal Inkremen 5 (hapus akun, persiapan rilis): pengodean Laravel dan Flutter dengan tes otomatis, ditutup black-box testing seluruh fitur di staging |
| Penyerahan | Sisa Inkremen 5: APK diserahkan ke hotel, UAT di staging (§6), lalu rilis |

Nama Inkremen 0–5 dipertahankan karena sudah dipakai di branch, PR, dan laporan `FLUTTER_API_INKREMEN_*.md`. Di sini
inkremen berarti paket kerja di dalam tahap konstruksi dan penyerahan, bukan rilis bertahap model inkremental. Kebutuhan
dan rancangan ditetapkan di §1–§4 sebelum konstruksi, dan keputusan §3 disetujui pembimbing. Perubahan kebutuhan yang
muncul saat konstruksi dikembalikan ke tahap pemodelan, ditinjau lagi, lalu konstruksi dilanjutkan.

Setiap paket konstruksi melewati rincian rancangan (field di `KONTRAK-API.md`), implementasi Laravel, implementasi
Flutter, tes otomatis dan kasus uji black-box, lalu laporan seperti `docs/FLUTTER_API_*.md` yang sudah ada. Satu PR per
repo per paket. Gerbang: `composer check` di Laravel; `flutter analyze --no-pub --fatal-infos`,
`dart run tool/check_domain_boundaries.dart`, dan `flutter test` di Flutter.

### Inkremen 0 — Fondasi

| Sisi | Pekerjaan |
| --- | --- |
| Laravel | Sanctum, guard `mobile`, `config/mobile.php`, `routes/mobile.php`, middleware §4.1.2, renderer galat, `GET /health`, `GET /config`, `SiteUrl`, tes kontrak; `KONTRAK-API.md` §1 (konvensi) dan §2 |
| Flutter | Rapikan repo: `git switch main` lalu `git pull`, hapus worktree sisa, tag `api-lama-v0.4` di `402d511`. Lalu env `dart-define-from-file`, header `X-Api-Key`, kode galat baru, `AppConfig` dari `GET /config`, skrip sinkron contoh kontrak |
| Selesai bila | Tes kontrak `health`, `config`, dan galat lulus; seluruh tes situs tetap lulus; aplikasi membaca `/health` dan `/config` dari server lokal, lalu dari staging setelah API dipasang di sana |

**Status Inkremen 0 (30 November 2026).** Di-merge lewat
[mibnusofyan/dominic_reservasi#52](https://github.com/mibnusofyan/dominic_reservasi/pull/52) (Laravel, branch
`mobile-api-foundation`) dan [mibnusofyan/dominic_mobile#6](https://github.com/mibnusofyan/dominic_mobile/pull/6)
(Flutter, branch `api-baru-fondasi-2026-11-30`):
- **Laravel:**
  - Sanctum 4.5 dengan guard `mobile` (provider `members`, tanpa sesi), tabel `personal_access_tokens`, dan
    `HasApiTokens` di `Member`.
  - `config/mobile.php` (`MOBILE_API_ENABLED`, `MOBILE_API_ACCESS_KEY`, `MOBILE_SITE_URL`) dan grup middleware `mobile`:
    bahasa, saklar, kunci akses staging, dan batas 120/menit/IP.
  - Renderer galat kontrak untuk semua alamat di bawah `/api/mobile`, `GET /health`, `GET /config`, `SiteUrl`, serta
    `KONTRAK-API.md` v1.0-draf §1–§2.
  - Tes: 30 tes baru (fondasi dan tujuh contoh kontrak). Seluruh 780 tes lulus; Pint dan Larastan bersih.
- **Flutter:** repo dirapikan (tag `api-lama-v0.4`), berkas `env/`, `X-Api-Key`, `ACCESS_KEY_INVALID`, `AppConfig`, dan
  `tool/sync_contract_fixtures.ps1`; 403 tes lulus. Uji asap live ke server lokal lulus. Laporan:
  `dominic_app/docs/FLUTTER_API_FONDASI.md`.
- **Penyesuaian dari rencana:** route fallback tidak diperlukan (renderer galat sudah menjawab 404 dan 405);
  `AssetUrl` menjadi `SiteUrl` (`MOBILE_SITE_URL`), karena dipakai untuk gambar dan halaman situs; `default_locale` tidak
  dikirim, karena `app()->setLocale()` ikut mengubah `app.locale`; `HotelScope` pindah ke Inkremen 1 bersama
  endpoint yang memakainya; `SessionState` dan `FixtureHttpClient` ditunda (§4.2).
- **Staging:** API Inkremen 0 terpasang di `dominicgroups.satriatech.com` sejak deploy 30 November 2026
  (`docs/rewrite/RUNBOOK-STAGING.md` §6.3 dan §10 di repo lama). Pada 1 Desember 2026 aplikasi membaca `/health` dan
  `/config` dari sana dengan kunci akses staging, jadi syarat selesai Inkremen 0 terpenuhi.
- **Belum:** migrasi `personal_access_tokens` di database pengembangan lokal (tes memakai database tes).

### Inkremen 1 — Informasi hotel, kamar, dan ketersediaan

| Sisi | Pekerjaan |
| --- | --- |
| Laravel | 14 endpoint katalog (§4.1.5) dan `HotelScope` (M-03). Tes per endpoint: cakupan hotel, validasi, data kosong, bahasa, gambar absolut. Tes bahwa hasil `/availability` sama dengan pencarian situs untuk masa menginap yang sama |
| Flutter | Model dan mapper §4.2; Home, Hotel Detail, Gallery, Review, Room, Searching, Result, Package, Event, Promo; hapus demo katalog |
| Black-box | Malam 0/1/7/8, kamar 0/1/5/6, tamu melebihi kapasitas (`too_small`), check-in kemarin, hotel nonaktif, kamar tanpa tarif (`rate_not_set`), jatah habis (`sold_out`) |
| Selesai bila | Contoh kontrak katalog lulus di kedua repo; layar katalog menampilkan data staging |

**Status Inkremen 1 (30 November 2026).** Laravel di branch `mobile-api-catalog`, Flutter di branch
`api-baru-katalog-2026-11-30`:
- **Laravel:**
  - 14 endpoint §4.1.5 di `HotelController`, `RoomController`, `AvailabilityController`, dan `CatalogController`;
    bentuk JSON di `Resources/`, validasi di `Requests/`. Semuanya memanggil kelas domain dan urutan halaman situs.
  - `HotelScope` (M-03, `MOBILE_HOTELS` berisi kode hotel); teks dari `PlainText` situs; gambar `{thumb, large}` absolut.
  - Tes: 53 baru, yaitu 15 contoh kontrak (data tetap dari `tests/Support/MobileCatalog.php`), 11 tes katalog, dan 27 tes
    ketersediaan dan extrabed. Kasus black-box di atas ada di `AvailabilityTest`, termasuk perbandingan dengan halaman
    pencarian situs untuk tiga urutan (RM2). Seluruh 833 tes lulus; Pint dan Larastan bersih.
  - `KONTRAK-API.md` v1.1-draf §3. Tidak ada perubahan pada kode situs; daftar §4.1.3 tetap.
- **Flutter:** model dan mapper §4.2, layar katalog, layar Promo pengganti menu Voucher, kontak hotel, urutan hasil, dan
  batas dari `GET /config` (`ConfigScope`). 414 tes lulus (11 baru). Uji asap live ke server lokal (5 hotel, 76 kamar)
  dan uji integrasi layar katalog di Windows desktop lulus. Laporan: `dominic_app/docs/FLUTTER_API_INKREMEN_1_KATALOG.md`.
- **Penyesuaian dari rencana:**
  - Demo katalog dihapus di Inkremen 3, bersama demo booking yang memesan kamarnya (§4.2).
  - `FixtureHttpClient` tidak dibuat.
  - Pencarian tanpa hotel di aplikasi ikut menampilkan hotel tanpa domain; situs grup menyembunyikannya hanya karena
    kamarnya tidak bisa ditautkan.
  - Acara dikirim seperti halaman acara situs (semua, terbaru lebih dulu); filter tanggal aplikasi berjalan di perangkat.
  - Subkategori galeri dikirim, tetapi belum ditampilkan aplikasi.
- **Staging (1 Desember 2026):** setelah deploy commit `f142129`, uji asap `live_api_smoke_test.dart` dan uji layar
  `live_catalog_test.dart` di Windows terhadap staging lulus. Terbaca 5 hotel, 76 kamar, dan 228 foto galeri. Untuk dua
  malam mulai tujuh hari lagi, 25 kamar bisa dipesan dan 1 kamar terlalu kecil. Syarat selesai Inkremen 1 terpenuhi.
  Data staging belum punya ulasan yang tampil, acara, promo, atau tarif extrabed untuk tanggal itu, jadi bagian itu
  masih diuji lewat contoh kontrak.

### Inkremen 2 — Akun dan profil

| Sisi | Pekerjaan |
| --- | --- |
| Laravel | Login (termasuk MD5 lama), Google, daftar dengan kode, kirim ulang, lupa dan reset password, logout, `me`, password, verifikasi email, negara, tamu berulang. Tabel `member_auth_codes`; notifikasi kode dua bahasa lewat antrean |
| Flutter | Login, Register, OTP, Reset Password, Profile, Edit Profile, Change Password; hapus demo akun dan poin |
| Black-box | Email tak terdaftar dan password salah dijawab sama; kode salah 5 kali; kode kedaluwarsa; kirim ulang sebelum 60 detik; telepon 10/11/19/20 digit; akun Google baru dan yang sudah tertaut |
| Selesai bila | Akun dari aplikasi bisa masuk di situs dan sebaliknya; member impor bisa masuk dan password-nya di-hash ulang; token kedaluwarsa dan idle ditolak |

**Status Inkremen 2 (1 Desember 2026).** Laravel di branch `mobile-api-account`, Flutter di branch
`api-baru-akun-2026-12-01`:
- **Laravel:**
  - 15 endpoint akun §4.1.5 di `AuthController`, `RegisterController`, `PasswordController`, `ProfileController`,
    `EmailVerificationController`, dan `CountryController`; validasi di `Requests/Account/` dengan aturan form situs.
  - Login lewat provider `members` (termasuk MD5 lama yang langsung di-hash ulang); login Google lewat `GoogleIdToken`
    (`firebase/php-jwt`, kunci publik Google) lalu `GoogleSignIn` apa adanya; tamu berulang dari `Discounts`.
  - Kode email di `App\Domain\Member\MemberAuthCodes` dan tabel `member_auth_codes`: HMAC, 30 menit, 5 percobaan, jeda
    60 detik, dikirim lewat antrean dengan muatan terenkripsi (`MemberEmailCode`, dua bahasa). Email yang tidak menerima
    kode mendapat baris pengganti, sehingga jawaban, verifikasi, dan jeda kirim ulang tidak membedakan email.
  - Token: `DeviceTokens` (satu token per `device_id`, 30 hari) dan aturan idle 14 hari di `AppServiceProvider`;
    pembatas `mobile-auth` dan `mobile-code`; jawaban akun `Cache-Control: no-store`.
  - Perubahan pada kode yang sudah ada tetap dalam daftar §4.1.3: #6 (jadwal `sanctum:prune-expired` dan pembersihan kode)
    dan #7 (pembatas serta aturan idle token).
  - `KONTRAK-API.md` v1.2-draf §4; 10 contoh kontrak baru. Seluruh 952 tes lulus; Pint dan Larastan bersih.
- **Flutter:**
  - Layar Login, Register (isian form situs dan pilihan negara), OTP (juga untuk verifikasi email), Reset Password,
    Profile (kartu tamu berulang dan pengingat verifikasi email), Edit Profile, dan Change Password (termasuk password
    pertama akun Google) memakai endpoint di atas.
  - Demo akun, poin, dan menu Voucher di Profile dihapus. Tanpa server, akun tidak tersedia; demo booking yang tersisa
    sampai Inkremen 3 punya tamu sendiri.
  - 422 tes lulus. Ke server lokal, uji asap live seluruh endpoint akun lulus dengan kode dibaca dari log email, begitu
    pula uji layar Windows: daftar, kode, profil, keluar, masuk, dan sesi yang dipulihkan.
  - Laporan: `dominic_app/docs/FLUTTER_API_INKREMEN_2_AKUN.md`.
- **Black-box** (tes di `tests/Feature/Api/Mobile/Account*Test.php`):
  - Email tak terdaftar, password salah, akun tanpa password, dan akun yang dihapus dijawab sama persis.
  - Kode salah: percobaan 1–4 `CODE_INVALID`, kelima `CODE_EXPIRED`, lalu kode yang benar pun ditolak.
  - Kode ditolak tepat 30 menit setelah dikirim dan masih diterima satu detik sebelumnya.
  - Kirim ulang pada detik ke-59 dijawab 429 dengan `Retry-After: 1`; pada detik ke-60 kode baru dikirim dan kode lama
    tidak berlaku.
  - Telepon: batasnya mengikuti form daftar dan profil situs (pola `Member::PHONE_PATTERN`, kolom 20 karakter), jadi 10,
    11, 19, dan 20 digit diterima; 6 dan 21 digit ditolak. Syarat minimal 11 digit milik checkout situs dan diuji di
    Inkremen 3.
  - Akun Google baru dibuat (201, `new_member`), yang sudah tertaut masuk walaupun email Google-nya berbeda, dan email
    yang sama ditautkan seperti situs.
- **Selesai bila:** akun yang didaftarkan lewat API bisa masuk di halaman masuk situs, member situs bisa masuk di API, member
  impor dengan MD5 masuk lewat API lalu password-nya di-hash ulang dan tetap diterima situs, token ditolak setelah 30 hari
  dan setelah 14 hari tidak dipakai. Semua dibuktikan tes di atas. Di server lokal, akun yang dibuat uji asap aplikasi
  juga masuk di halaman masuk situs, dan profil situs menampilkan data yang diisi lewat aplikasi.
- **Staging (1 Desember 2026),** setelah deploy merge PR #57 (`9bc13aa`):
  - Pemeriksaan tanpa akun lulus: daftar negara, login dengan email tak terdaftar (401), verifikasi tanpa pendaftaran,
    isian daftar yang salah, token yang tidak ada atau palsu, dan token Google palsu. Jawaban yang terakhir
    `GOOGLE_TOKEN_INVALID`, jadi client ID Google sudah terpasang di staging.
  - Lewat aplikasi Windows, pengguna mendaftar, memverifikasi dengan kode dari log server, keluar, masuk lagi, mengubah
    telepon, dan mengganti password: semuanya lulus. Staging memakai `MAIL_MAILER=log` (`RUNBOOK-STAGING.md` §9), jadi
    kode dibaca dari `storage/logs`, bukan dari kotak masuk.
  - Temuan 1: LiteSpeed staging menolak `PATCH` dan `PUT` dengan halaman 403 sebelum sampai ke Laravel, kemungkinan
    karena aturan ModSecurity host. Aplikasi kini mengirim keduanya sebagai `POST` dengan `X-HTTP-Method-Override`
    (KONTRAK §1.1), seperti form situs memakai `_method`; sesudahnya ubah telepon dan ganti password lulus.
  - Temuan 2: semua popup aplikasi gagal tampil di jendela yang lebih lebar dari sekitar 413 px, karena lebar minimalnya
    (90% layar) melewati maksimal 372 px. Bug ini dari desain awal; diperbaiki dan diuji di jendela lebar.
  - Temuan 3: jawaban 401 karena token tidak ada atau salah belum `Cache-Control: no-store`; diperbaiki.
- **Belum:** login Google di HP, yang menunggu client OAuth hotel (M-14), dan uji di HP.
- **Penyesuaian dari rencana dan kontrak lama:**
  - Form daftar memakai isian situs (`first_name`, `last_name`, `phone`, `country_id`, `privacy`, `accepts_marketing`),
    bukan `name` kontrak lama.
  - Semua kode berlaku 30 menit, termasuk kode daftar (kontrak lama 10 menit), supaya email yang lewat antrean tetap
    sempat dipakai.
  - `device_name` tidak dipakai, karena token hanya diberi nama `device_id` (M-08).
  - `email_verified` Google diputuskan `GoogleSignIn`, sama dengan situs: akun Google yang sudah tertaut tetap bisa masuk.

### Inkremen 3 — Pemesanan dan pembayaran

| Sisi | Pekerjaan |
| --- | --- |
| Laravel | Perubahan §4.1.3 #4–#5; quote; booking dengan idempoten; status bayar; riwayat dan detail; invoice; halaman kembali; tabel `api_idempotency_keys` |
| Flutter | Checkout dengan kode promo, Payment, Order Confirmation, Booking, Booking Detail, deep link; hapus voucher, metode bayar, dan demo booking |
| Black-box | Delapan alasan kode promo ditolak; kode promo vs tamu berulang (yang lebih besar dipakai); harga berubah di antara quote dan pesan; kamar terakhir dipesan orang lain; tombol pesan ditekan dua kali; email belum terverifikasi; extrabed di kamar yang tidak mengizinkan; batas bayar lewat; booking dibatalkan staf |
| Selesai bila | Booking aplikasi tampil di panel admin dan ekspor dengan `source = mobile`; satu pembayaran Doku sandbox di staging lunas lewat notifikasi dan, saat notifikasi dimatikan, lewat polling; kirim ulang `POST /bookings` dengan kunci sama menghasilkan satu booking |

**Status Inkremen 3 (2 Desember 2026).** Laravel di branch `mobile-api-booking`, Flutter di branch
`api-baru-pemesanan-2026-12-01`:
- **Laravel:**
  - 6 endpoint §4.1.5 di `BookingController` (quote dan pesan) dan `MyBookingController` (riwayat, detail, status bayar,
    invoice), lewat `Quoter` dan `PlaceBooking` situs dengan `source = mobile`. Bentuk JSON di `QuoteResource` dan
    `BookingResource`; validasi di `Requests/Booking/` dengan aturan `CheckoutRequest` situs.
  - `Idempotency-Key` lewat middleware `Idempotent` dan tabel `api_idempotency_keys`, yang dibersihkan `model:prune`
    setelah 24 jam.
  - Status bayar bertanya ke Doku lewat `DokuPayments::check` situs, setelah tagihan berumur 60 detik dan paling sering
    sekali per 15 detik per tagihan.
  - `routes/mobile-pages.php`: `/mobile/return/{code}` dengan tombol `dominic://bookings/{code}`, invoice bertanda tangan
    30 menit untuk browser (`invoice_url`), dan halaman bayar tiruan bertanda tangan untuk lokal.
  - Perubahan kode situs tetap dalam daftar §4.1.3: #1 (halaman), #4 (`source`), #5 (`callback_url` dan pembayaran
    tiruan lewat `AppLinks`), #6 (pembersihan kunci idempoten), dan #7 (pembatas `mobile-booking` dan
    `mobile-payment-status`).
  - `KONTRAK-API.md` v1.3-draf §5; 8 contoh kontrak baru. Tes baru: 24 quote, 27 pesan, riwayat, status bayar, dan
    invoice (22), 7 halaman, dan 8 contoh kontrak: 88 tes. Seluruh 1045 tes lulus; Pint dan Larastan bersih.
- **Flutter:** Checkout (kode promo, nama tamu dan telepon dari profil, penjemputan hanya bila hotel menyediakan, extra
  bed sesuai sisa), Payment tanpa daftar metode, Booking dan Booking Detail (status `cancelled`, unduh invoice, catatan
  pembayaran setelah batas bayar), dan deep link `dominic://bookings/{code}` lewat `app_links`. Voucher, metode bayar, dan
  demo katalog serta booking dihapus; data demo pindah ke `test/support` sebagai data tes, dan `DemoAppState` menjadi
  `SessionState`. 418 tes lulus. Ke server lokal dengan pembayaran tiruan, uji asap live endpoint pemesanan lulus,
  begitu pula uji layar Windows: masuk, quote, kode promo ditolak, pesan, bayar di halaman tiruan, status lunas lewat
  polling, dan invoice. Laporan: `dominic_app/docs/FLUTTER_API_INKREMEN_3_PEMESANAN.md`.
- **Black-box** (tes di `tests/Feature/Api/Mobile/Booking*Test.php` dan `MyBookingsTest.php`):
  - Delapan alasan kode promo ditolak, dengan teks halaman checkout situs.
  - Kode promo lawan tamu berulang: yang lebih besar dipakai, dan kode yang berlaku tetapi kalah besar dijelaskan.
  - Harga berubah di antara quote dan pesan: 409 `PRICE_CHANGED` dengan rincian baru, tanpa booking.
  - Kamar terakhir dipesan orang lain: 409 `ROOM_UNAVAILABLE` (`sold_out`).
  - Tombol pesan ditekan dua kali: kunci yang sama menghasilkan satu booking dan jawaban yang sama persis; kunci sama
    dengan isi lain 422; permintaan pertama yang belum selesai 409.
  - Email belum terverifikasi: 403 tanpa booking. Telepon 10 digit ditolak, 11 digit diterima.
  - Extrabed di kamar yang tidak mengizinkan: 422 `EXTRABED_NOT_ALLOWED`; extrabed habis: 409.
  - Batas bayar lewat: `expired` walaupun `bookings:expire` belum berjalan. Booking dibatalkan staf: `cancelled`.
- **Selesai bila:** terpenuhi di staging pada 2 Desember 2026.
  - Booking aplikasi tercatat `source = mobile` dan dihitung untuk kuota kode promo seperti booking situs (tes).
  - Di panel admin, booking aplikasi tampil dengan Sumber "Aplikasi mobile". Di ekspor Excel, booking itu ikut sebagai
    baris biasa, karena ekspor situs memang tidak punya kolom sumber.
  - Satu pembayaran Doku sandbox lunas lewat notifikasi, dan satu lagi lewat polling saat notifikasi dimatikan.
  - Kiriman ulang dengan kunci sama menghasilkan satu booking, di tes, di server lokal, dan di staging.
- **Staging (2 Desember 2026),** setelah deploy merge PR #59 (`5f90eff`):
  - Pemeriksaan tanpa akun lulus:
    - keenam endpoint 401 dengan `no-store`, dan tanpa kunci akses 403;
    - `/mobile/return/{code}` terbuka tanpa kata sandi situs, dengan tombol `dominic://bookings/{code}`;
    - invoice dan halaman bayar tiruan tanpa tanda tangan 403.
  - Uji asap aplikasi dengan akun member staging pengguna lulus:
    - quote sama dengan ketersediaan, dan kode promo tak dikenal dijelaskan;
    - booking 201 dengan halaman Doku sandbox, dan kiriman ulang dengan kunci sama menghasilkan booking yang sama;
    - server mencatat satu kunci idempoten untuk kedua kiriman itu;
    - status bayar, detail, riwayat, dan 404 untuk kode yang tidak ada.
  - Lewat aplikasi Windows, pengguna membayar dua booking dengan QRIS. Catatan Doku per tagihan dibaca di server dengan
    blok yang hanya membaca (bukti di repo Flutter, `docs/baseline/2026-12-02-api-pemesanan-staging/`):
    - booking A lunas lewat notifikasi: polling aplikasi masih mendapat PENDING dari Doku, lalu notifikasi SUCCESS
      melunasinya delapan detik kemudian;
    - booking B lunas lewat polling: Notify URL QRIS di Back Office Doku dialihkan sementara ke alamat staging yang
      dijawab 404, lalu dikembalikan. Tanpa notifikasi, cek status dari polling aplikasi mendapat SUCCESS 63 detik
      setelah tagihan dibuat, di luar jadwal `payments:reconcile`.
  - Ketiga booking tampil di panel admin dengan Sumber "Aplikasi mobile", beserta tagihan dan riwayat statusnya. Ekspor
    Excel memuat booking aplikasi dengan status yang benar.
  - `payments:reconcile` menanyakan booking uji yang tidak dibayar ke Doku setiap lima menit.
  - Temuan 1: uji asap aplikasi belum mengirim kunci akses staging; diperbaiki di repo Flutter.
  - Temuan 2: Doku menamai kanal QRIS `QRIS_DOKU` di notifikasi dan `QRIS` di cek status, jadi metode tagihan di panel
    admin bergantung pada jalur pelunasan. Ini perilaku situs; API tidak mengirim metode.
  - Temuan 3: ekspor situs tidak punya kolom sumber. Menambahkannya berarti mengubah kode situs di luar daftar §4.1.3,
    jadi belum dikerjakan.
- **Penyesuaian dari rencana:**
  - `invoice_url` bertanda tangan ditambahkan, karena browser tidak membawa token aplikasi; `GET
    /me/bookings/{code}/invoice` tetap ada.
  - Quote menjawab 200 juga untuk kamar yang tidak bisa dipesan, dengan alasannya di `problem`, seperti halaman checkout
    situs.
  - Hotel tanpa akun pembayaran dijawab 503 `PAYMENT_NOT_CONFIGURED` sebelum booking ditulis.
- **Belum:** uji di HP (Custom Tabs dan deep link). Di Windows skema `dominic://` tidak didaftarkan, jadi status di
  desktop dipastikan lewat polling.

### Inkremen 4 — Ulasan dan keanggotaan

| Sisi | Pekerjaan |
| --- | --- |
| Laravel | `POST /me/bookings/{code}/review`; status ulasan di detail booking |
| Flutter | Formulir ulasan, tampilan balasan hotel, kartu tamu berulang dirapikan, layar Notifikasi disembunyikan, terjemahan `en` dilengkapi |
| Black-box | Rating 0/1/5/6; komentar melebihi batas; booking belum check-out; ulasan kedua untuk booking yang sama |
| Selesai bila | Ulasan dari aplikasi masuk moderasi panel admin; setelah diterbitkan tampil di aplikasi dan situs |

**Status Inkremen 4 (2 Desember 2026).** Di-merge lewat
[mibnusofyan/dominic_reservasi#61](https://github.com/mibnusofyan/dominic_reservasi/pull/61) (Laravel, branch
`mobile-api-review`) dan [mibnusofyan/dominic_mobile#13](https://github.com/mibnusofyan/dominic_mobile/pull/13)
(Flutter, branch `api-baru-ulasan-2026-12-02`):
- **Laravel:**
  - `POST /me/bookings/{code}/review` di `ReviewController` API, dengan alur formulir ulasan situs: syarat
    `Booking::isReviewable()` (lunas dan tanggal check-out sudah lewat), aturan validasi formulir situs (penilaian
    bilangan bulat 1–5, komentar opsional paling panjang `booking.max_review_comment`), satu ulasan per booking lewat
    indeks unik `reviews.booking_id`, dan status `pending` sampai staf menampilkannya di panel admin. Jawabannya MyReview:
    objek ulasan §3.7 ditambah `status` dan `created_at` (`ContentResource::myReview`).
  - BookingDetail mendapat `reviewable` (syarat tautan "Tulis ulasan" di halaman booking situs) dan `review` (ulasan
    member, dari aplikasi maupun situs, apa pun statusnya).
  - Kode galat `REVIEW_NOT_ALLOWED` dan `REVIEW_ALREADY_SUBMITTED` (409), dua bahasa.
  - Tidak ada perubahan pada kode situs dan tidak ada tabel baru; daftar §4.1.3 tetap.
  - `KONTRAK-API.md` v1.4-draf §6 (perbedaan dengan kontrak lama pindah ke §7); 5 contoh kontrak baru (`review`,
    `booking-reviewed`, tiga galat), dan `booking` mendapat dua field. Tes baru: 32 di `ReviewTest` dan 5 contoh kontrak,
    37 tes. Seluruh 1079 tes lulus; Pint dan Larastan bersih.
- **Flutter:**
  - Formulir ulasan dari Booking Detail: lima bintang dengan label situs, komentar dengan batas dari `GET /config`, dan
    catatan moderasi. Setelah dikirim, detail booking menampilkan ulasan itu, status moderasinya, dan balasan hotel.
  - Balasan hotel kini berjudul "Balasan dari {hotel}" dengan tanggalnya, juga di daftar ulasan hotel.
  - Kartu tamu berulang dipisah dari pengingat verifikasi email dan diberi bilah kemajuan ke tingkat berikutnya.
  - Layar Notifikasi dihapus bersama pintunya di Home dan Profile (M-13).
  - Teks aplikasi dua bahasa: bahasa Inggris mengikuti pilihan Bahasa di Profile, bawaan tetap Indonesia. Teks lapisan
    domain diterjemahkan di lapisan presentasi, jadi domain tetap bebas Flutter.
  - 446 tes lulus (28 baru). Ke server lokal, uji asap live ulasan dan uji layar Windows lulus. Laporan:
    `dominic_app/docs/FLUTTER_API_INKREMEN_4_ULASAN.md`.
- **Black-box** (tes di `tests/Feature/Api/Mobile/ReviewTest.php`):
  - Penilaian 0 dan 6 ditolak (422 `fields.rating`), 1 dan 5 diterima; penilaian kosong, pecahan, dan teks ditolak.
  - Komentar 2.001 huruf ditolak, 2.000 diterima, juga 2.000 huruf beraksen (dihitung per huruf, seperti situs).
  - Booking belum check-out (check-out hari ini, atau belum menginap) dan booking menunggu, kedaluwarsa, gagal, atau
    dibatalkan: 409 `REVIEW_NOT_ALLOWED`. Check-out kemarin bisa diulas.
  - Ulasan kedua untuk booking yang sama: 409 `REVIEW_ALREADY_SUBMITTED` dan ulasan pertama tidak berubah; begitu pula
    kiriman bersamaan (indeks unik) dan booking yang sudah diulas lewat formulir situs.
- **Selesai bila:** terpenuhi di staging pada 2 Desember 2026, kecuali tampilan beranda situs hotel di staging, yang
  menunggu host hotel staging.
  - Tes Pest: ulasan dari aplikasi tampil di panel admin, Ulasan, dengan status Menunggu moderasi; setelah staf
    menampilkan dan membalasnya, ulasan itu tampil di `GET /hotels/{id}/reviews`, di beranda situs, dan di detail booking
    pemiliknya dengan balasannya.
  - Server lokal: uji asap aplikasi menulis ulasan; setelah ulasan itu ditampilkan dan dibalas di database lokal,
    aplikasi dan beranda situs lokal menampilkannya.
  - Staging: rincian di bawah.
- **Staging (2 Desember 2026),** setelah deploy merge PR #61 (`c463d58`):
  - Pemeriksaan tanpa akun lulus: `POST /me/bookings/{code}/review` tanpa token atau dengan token palsu 401 dengan
    `no-store`, dalam bahasa permintaan; tanpa kunci akses 403; metode `GET` 405. `GET /config` mengirim batas komentar
    2000.
  - Booking A dan B dari uji Inkremen 3 menginap 2–3 Desember, jadi baru bisa diulas mulai 4 Desember. Atas pilihan
    pengguna, booking lunas `UJI-ULASAN-STG` (menginap 25–26 November) dibuat lewat tinker di server untuk member, hotel,
    dan kamar booking A, dengan catatan data uji di permintaan khusus.
  - Lewat aplikasi Windows, pengguna menulis ulasan 4 bintang untuk booking itu. Ulasan masuk panel admin, Ulasan, sebagai
    Menunggu moderasi; atas izin pengguna, ulasan itu ditampilkan dan dibalas lewat Claude in Chrome.
  - Sesudahnya `GET /hotels/1/reviews` mengirim ulasan itu dengan balasan hotel dan `replied_at`, rating hotel menjadi 4.0
    dari 1 ulasan, dan detail booking di aplikasi menampilkan balasan hotel.
  - Beranda situs hotel belum bisa dibuka di staging karena host hotelnya belum terdaftar di DNS (`RUNBOOK-STAGING.md`
    §7). Atas pilihan pengguna, bagian itu memakai `GET /hotels/{id}/reviews`, yang memakai saringan ulasan tampil yang
    sama dengan beranda, ditambah bukti beranda lokal dan tes Pest.
  - Bukti: `dominic_app/docs/baseline/2026-12-02-api-ulasan-staging/`, tanpa data tamu.
- **Penyesuaian dari rencana:**
  - Isian diperiksa lebih dulu, baru bookingnya, seperti endpoint pemesanan; situs memeriksa booking lebih dulu karena
    formulirnya dibuka lewat tautan bertanda tangan.
  - Tanpa pembatas permintaan khusus dan tanpa `Idempotency-Key`: endpoint butuh token, dan satu ulasan per booking
    sudah dijaga indeks unik.
  - Layar Notifikasi dihapus, bukan sekadar disembunyikan, karena isinya data contoh (M-07).
  - Terjemahan memakai pasangan teks di tempat (`context.tr`), bukan berkas ARB; label yang sejak awal berbahasa Inggris
    di mode Indonesia tidak diubah.
  - Jawaban FAQ Pusat Bantuan diterjemahkan apa adanya; sebagian berasal dari aplikasi demo dan perlu ditinjau hotel.
- **Belum:** beranda situs hotel di staging (menunggu host hotel staging) dan uji di HP.

### Inkremen 5 — UAT dan rilis

| Sisi | Pekerjaan |
| --- | --- |
| Laravel | `DELETE /me` (M-11); skenario API di `scripts/load-test.mjs`; aktifkan `MOBILE_API_ENABLED` di produksi setelah cutover |
| Flutter | ID paket dan kunci rilis (M-14), client OAuth Android, kebijakan privasi, formulir Data Safety, uji di HP |
| Pengujian | Black-box testing seluruh fitur di staging dengan kasus uji semua inkremen (penutup tahap konstruksi); setelah APK diserahkan ke hotel, UAT di staging (tahap penyerahan, §6) |
| Selesai bila | UAT mencapai ambang yang ditetapkan di BAB III (saat ini minimal 60%); aplikasi dan API berjalan di produksi |

**Status hapus akun Inkremen 5 (9 Desember 2026).** Di-merge lewat
[mibnusofyan/dominic_reservasi#70](https://github.com/mibnusofyan/dominic_reservasi/pull/70) (Laravel, branch
`mobile-api-delete-account`) dan [mibnusofyan/dominic_mobile#15](https://github.com/mibnusofyan/dominic_mobile/pull/15)
(Flutter, branch `api-baru-hapus-akun-2026-12-08`):
- **Keputusan pengguna untuk M-11:**
  - Profil dianonimkan; booking, pembayaran, dan invoice disimpan.
  - Penghapusan ditolak selama ada booking aktif.
  - Konfirmasi dengan password, atau dengan kode email untuk akun tanpa password; halaman web memakai kode email.
  - Email yang dihapus bisa mendaftar lagi sebagai akun baru tanpa riwayat.
- **Laravel:**
  - `DELETE /me` (`AccountDeletionController`) dikonfirmasi dengan password (termasuk MD5 sistem lama) atau kode email.
    `MemberDeletion` lalu bekerja dalam satu transaksi yang mengunci baris member:
    - menghapus token, tautan Google, kode email, tautan atur password, dan kunci idempoten;
    - mengosongkan data pribadi member, lalu menghapusnya lunak.
  - Booking, pembayaran, dan invoice tetap ada, termasuk salinan data tamunya. Panel admin menulis "(akun sudah
    dihapus)", ulasan tampil dengan nama "Tamu", dan pemberitahuan dikirim ke email lama.
  - `POST /me/deletion-code` (tujuan kode baru `AuthCodePurpose::DeleteAccount`) melayani akun yang hanya masuk lewat
    Google.
  - Halaman web `/mobile/delete-account` (`AccountDeletionPageController`) bisa dipakai tanpa aplikasi dan tanpa sesi.
    Langkahnya: email, lalu kode dan persetujuan, lalu akun dihapus seperti `DELETE /me`. Alamat ini didaftarkan di Play
    Console.
  - Kode galat `ACCOUNT_HAS_ACTIVE_BOOKINGS` (409) membawa `booking_codes`, dalam dua bahasa. Booking dianggap aktif
    bila menunggu bayar sebelum batas bayar, atau lunas dengan check-out hari ini atau nanti.
  - Ada satu perubahan kode situs, dicatat sebagai §4.1.3 #8 atas persetujuan pengguna pada 9 Desember 2026. Di panel
    admin, formulir Batalkan booking tidak lagi menawarkan email pemberitahuan untuk akun member yang sudah dihapus,
    karena alamat emailnya sudah kosong. Tidak ada tabel baru.
  - `KONTRAK-API.md` menjadi v1.5-draf §7; perbedaan dengan kontrak lama pindah ke §8. Ada 3 contoh kontrak baru
    (`account-deleted` dan dua galat) dan 69 tes baru:
    - 40 di `AccountDeletionTest`;
    - 24 di `AccountDeletionPageTest`;
    - 1 di `AccountGoogleTest`;
    - 1 di `CancelBookingTest` (panel admin);
    - 3 contoh kontrak.

    Seluruh 1190 tes lulus; Pint dan Larastan bersih.
- **Flutter:**
  - Menu Hapus Akun di Profile membuka dialog berisi:
    - penjelasan data yang dihapus dan yang disimpan;
    - isian password, atau kode email untuk akun tanpa password;
    - centang persetujuan.

    Bila masih ada booking aktif, dialog menampilkan kode bookingnya dan akun tidak dihapus.
  - Setelah berhasil, aplikasi keluar dari Google, mengakhiri sesi tanpa `POST /auth/logout`, lalu membuka Login dengan
    pesan.
  - `DELETE` dikirim sebagai `POST` dengan `X-HTTP-Method-Override`, seperti `PATCH` dan `PUT`.
  - 457 tes lulus (11 baru). Laporan: `dominic_app/docs/FLUTTER_API_INKREMEN_5_HAPUS_AKUN.md`.
- **Black-box** (tes di `tests/Feature/Api/Mobile/AccountDeletionTest.php` dan `AccountDeletionPageTest.php`):
  - Booking aktif:
    - Batas bayar 1 detik lagi menahan penghapusan (409); batas bayar tepat sekarang tidak.
    - Booking lunas dengan check-out hari ini menahan; check-out kemarin tidak.
    - Booking kedaluwarsa, gagal, atau dibatalkan tidak menahan.
  - Password salah dijawab 422 `fields.password` tanpa menghapus apa pun. Permintaan ke-6 dalam semenit dijawab 429.
  - Kode email:
    - Kode 5 angka, 7 angka, atau berhuruf ditolak.
    - Kode berlaku sampai detik ke-1.799 dan tidak berlaku pada detik ke-1.800.
    - Kode baru ditolak pada detik ke-59 (429) dan dikirim pada detik ke-60.
    - Salah ke-5 membuat kode tidak berlaku.
  - Halaman web: email 150 karakter diterima dan 151 ditolak. Email yang tidak terdaftar dijawab sama, tanpa mengirim
    email.
- **Selesai bila (bagian hapus akun):** terpenuhi di staging pada 9 Desember 2026. Setelah akun dihapus, login gagal
  dan booking lamanya tetap ada di panel admin. Ini lulus di tes, di uji asap lokal, dan di staging.
- **Staging (9 Desember 2026),** setelah deploy merge PR #70 (`2ec5c99`), dengan aplikasi Windows dari `main`
  dominic_mobile `0481fe3` dan `env/staging.json`:
  - Pemeriksaan tanpa akun lulus. Halaman `/mobile/delete-account` dijawab 200 tanpa kata sandi situs. `DELETE /me`
    (sebagai `POST` dengan `X-HTTP-Method-Override`) dan `POST /me/deletion-code` tanpa token dijawab 401
    `UNAUTHENTICATED`.
  - Pengguna mendaftarkan member uji baru lewat situs. Booking `DM-QE69VF` dari aplikasi dibiarkan menunggu bayar.
    Selama itu, penghapusan dari aplikasi dan dari halaman web sama-sama ditolak dengan kode booking itu, dan akun tetap
    ada.
  - Penjadwal lalu mengubah booking itu menjadi Kedaluwarsa. Sesudahnya, penghapusan dari aplikasi dengan password
    berhasil: aplikasi membuka Login dengan pesan, dan login lagi ditolak. Panel admin tetap menyimpan booking beserta
    salinan data tamunya, dengan Akun member "(akun sudah dihapus)".
  - Email yang sama berhasil mendaftar lagi sebagai akun baru, tanpa riwayat booking. Akun baru itu lalu dihapus lewat
    halaman web dengan kode dari log server, dan aplikasi yang masih masuk dengan akun itu meminta login lagi.
  - Tidak diuji di staging:
    - kode email untuk akun tanpa password, yang menunggu client OAuth hotel (M-14);
    - catatan formulir Batalkan (§4.1.3 #8) dan ulasan "Tamu", karena pengguna memilih member uji baru.

    Ketiganya teruji dengan tes.
  - Bukti ada di `dominic_app/docs/baseline/2026-12-09-api-hapus-akun-staging/`, tanpa data member. Kasus HA-STG ada di
    §5.4 laporan Flutter.
- **Penyesuaian dari rencana:**
  - Profil dianonimkan, tidak hanya dihapus lunak, karena Google Play tidak menganggap akun yang hanya dinonaktifkan
    sebagai akun yang dihapus.
  - `POST /me/deletion-code` dan halaman web hapus akun ditambahkan.
  - Server juga menerima kode dari akun yang punya password, tetapi aplikasi hanya meminta password untuk akun itu.
  - Daftar §4.1.3 bertambah satu baris (#8), karena formulir Batalkan booking di panel admin memakai email akun, yang
    kosong setelah akun dihapus.
- **Belum:**
  - uji di HP;
  - pendaftaran alamat halaman web di Play Console.

**Status dokumen black-box Inkremen 5 (9 Desember 2026).** Dokumen black-box Inkremen 0–4 dan hapus akun selesai.
- [UJI-BLACKBOX.md](UJI-BLACKBOX.md) memuat 356 kasus dalam format §6, disusun dengan *equivalence partitioning* dan
  *boundary value analysis*: 283 kasus Inkremen 0–4 dan 73 kasus hapus akun (§8 dokumen itu). Tiap kasus merujuk tes
  atau berkas bukti.
  - Inkremen 0–4: 269 kasus diuji ulang otomatis pada 8 Desember 2026.
    - Pest `tests/Feature/Api/Mobile` pada commit `6e89647`, sebelum hapus akun di-merge, di basis data uji terpisah:
      329 tes lulus.
    - `flutter test` pada `dominic_app` commit `964f1a7`: 446 tes lulus, 8 uji live dilewati.
  - Hapus akun: 65 kasus diuji ulang otomatis pada 9 Desember 2026.
    - Pest untuk lima berkas yang dirujuk, pada commit `d6e6838`, di basis data uji terpisah: 136 tes lulus, termasuk
      69 tes hapus akun.
    - `flutter test` pada `dominic_app` commit `895a501`: 457 tes lulus, 8 uji live dilewati.
  - 22 kasus diuji manual di staging, dengan bukti di `dominic_app/docs/baseline/`: 14 kasus Inkremen 0–4 pada 1–2
    Desember 2026 dan 8 kasus hapus akun pada 9 Desember 2026.
  - Hasil: 356 lulus, 0 gagal.
  - Yang belum diuji tercatat di §9 dokumen itu:
    - uji di HP;
    - login Google di HP (M-14);
    - beranda situs hotel di staging;
    - di staging: kode hapus akun dari aplikasi (juga menunggu M-14), catatan formulir Batalkan, dan ulasan "Tamu".
      Ketiganya teruji dengan tes.
- **Belum selesai di Inkremen 5, selain hapus akun:**
  - skenario API di `scripts/load-test.mjs`;
  - UAT di staging;
  - persiapan rilis: ID paket, kunci rilis, client OAuth Android, kebijakan privasi, dan Data Safety;
  - uji di HP;
  - API di produksi setelah cutover.

**Ketergantungan:**
- Inkremen 1 dan 2 bisa dikerjakan bersamaan setelah Inkremen 0; Inkremen 3 butuh keduanya.
- Rilis produksi menunggu cutover sistem baru (RENCANA-REWRITE Fase 8), karena aplikasi menulis ke database baru.
  Pengembangan dan UAT bisa berjalan lebih dulu di lokal dan staging.
- Uji pembayaran sungguhan butuh kredensial Doku sandbox di staging. Sebelum itu dipakai pembayaran tiruan.

---

## 6. Pengujian

| Lapisan | Isi |
| --- | --- |
| Laravel, per endpoint | Pest: jalur berhasil, validasi, 401 dan 404, isolasi data antar-member, cakupan hotel, bahasa |
| Kontrak | Respons dicocokkan persis dengan `tests/Fixtures/api/mobile/v1/*.json`, sampai tipe nilai (`{}` vs `[]`, `5.0` vs `5`). `UPDATE_CONTRACT=1` membuat ulang berkas setelah perubahan yang disengaja. Flutter mendekode berkas yang sama |
| Konsistensi (RM2) | Quote API sama dengan `Quoter` untuk kasus `GoldenPriceTest`; ketersediaan API sama dengan pencarian situs; booking aplikasi dihitung untuk tamu berulang dan kuota kode promo; booking aplikasi tampil di panel admin |
| Konkurensi | Uji proses paralel `PlaceBooking` yang sudah ada tetap; ditambah kirim ulang `POST /bookings` dengan kunci sama |
| Keamanan | Token member lain, token kedaluwarsa dan idle, kode salah berulang, batas permintaan, tanpa `X-Api-Key` di staging |
| Flutter | Tes kontrak mapper, widget test dengan repository palsu, uji integrasi live ke staging, uji HP (Custom Tabs, deep link, polling) |
| Black-box (RM3) | Kasus uji per inkremen dengan *equivalence partitioning* dan *boundary value analysis* (contoh di §5). Format: ID, skenario, masukan, hasil yang diharapkan, hasil, status |
| UAT (RM3) | Di staging dengan Doku sandbox; responden tamu, bukan hanya staf; skenario tugas: cari kamar, pesan, bayar, lihat booking, tulis ulasan; kuesioner Likert sesuai BAB III |

---

## 7. Lingkungan

| Lingkungan | Pengaturan |
| --- | --- |
| Lokal | Server di port 8010 seperti `.claude/launch.json` (`php artisan serve --port=8010`), dengan pekerja antrean berjalan; `adb reverse tcp:8010 tcp:8010`; `API_BASE_URL=http://127.0.0.1:8010/api/mobile/v1`; `PAYMENT_GATEWAY=fake` dengan halaman bayar tiruan bertanda tangan untuk booking aplikasi; `MAIL_MAILER=log` (kode verifikasi terbaca di log); `MOBILE_SITE_URL` diisi alamat yang bisa dijangkau HP |
| Staging | `/api/mobile/v1` di host situs grup staging; `MOBILE_API_ACCESS_KEY`; Doku sandbox dengan Notification URL ke staging; pekerja antrean aktif |
| Produksi | `https://dominicgroups.com/api/mobile/v1` setelah cutover; flag mati sampai rilis. Rollback: matikan flag; booking yang sudah dibuat tetap diproses notifikasi Doku dan jadwal biasa |

---

## 8. Risiko

| Risiko | Mitigasi |
| --- | --- |
| Rumusan masalah tidak lagi sesuai sistem baru (poin dan voucher, "tanpa mengubah kode") | M-01 dan M-02 disetujui pembimbing; rumusan RM1 dan RM2 di proposal sudah disesuaikan dengan keduanya (8 Desember 2026) |
| Kebutuhan berubah setelah konstruksi dimulai (kelemahan metode *waterfall*) | Kebutuhan dan rancangan ditetapkan sebelum konstruksi; perubahan dikembalikan ke tahap pemodelan, ditinjau lagi, lalu konstruksi dilanjutkan (§5) |
| Cutover sistem baru tertunda | API dan UAT di staging tidak bergantung pada cutover; hanya rilis yang menunggu |
| Kredensial Doku sandbox belum ada (seperti K-04 lama) | Sudah terpasang di staging bersama Notification URL-nya (30 November 2026, `RUNBOOK-STAGING.md` §6.4); pengembangan lokal tetap memakai pembayaran tiruan |
| Email kode terlambat karena antrean | Pekerja antrean dipantau; kirim ulang dengan jeda 60 detik |
| Staging tidak mengirim email (`MAIL_MAILER=log`, `RUNBOOK-STAGING.md` §9) | Kode uji dibaca dari log server; penyedia email sungguhan baru dipasang setelah ada pengalih email di luar produksi |
| Firewall host menolak `PATCH`, `PUT`, dan `DELETE` dengan 403 (terjadi di staging) | Aplikasi mengirim ketiganya sebagai `POST` dengan `X-HTTP-Method-Override`, yang dibaca Laravel (KONTRAK §1.1) |
| Pendaftaran oleh bot tanpa Turnstile | Pembatas per IP dan per email; akun baru tidak bisa booking sebelum emailnya terbukti |
| URL gambar relatif | `SiteUrl` dan `MOBILE_SITE_URL`, diperiksa tes kontrak |
| Aturan bisnis bercabang antara situs dan aplikasi | API hanya memanggil `app/Domain`, tidak menyalin aturan; tes konsistensi §6 |
| Login Google gagal di HP | Client OAuth Android (nama paket dan SHA-1 kunci rilis serta Play App Signing) dibuat di project hotel sejak Inkremen 2 |
| Persyaratan Play Store | Kebijakan privasi (halaman situs sudah ada), hapus akun (M-11), Data Safety, target SDK 36 |

---

## 9. Langkah berikutnya

Sudah selesai per 9 Desember 2026:
- M-01 sampai M-14 disetujui pembimbing, dan repo Flutter dirapikan.
- Proposal disesuaikan per 8 Desember 2026: RM1 dan RM2 mengikuti M-01 dan M-02, metode menjadi *waterfall*, dan BAB III
  ditulis (§1.3).
- Inkremen 0 sampai 4 di-merge dan diuji di staging, termasuk:
  - pembayaran Doku sandbox lewat notifikasi dan lewat polling;
  - ulasan dari aplikasi yang dimoderasi di panel admin.
- Dari Inkremen 5 (§5): hapus akun (M-11) di-merge dan lulus uji staging pada 9 Desember 2026, dan dokumen black-box
  Inkremen 0–4 beserta hapus akun ([UJI-BLACKBOX.md](UJI-BLACKBOX.md)) selesai.

1. Selesaikan sisa hapus akun: daftarkan alamat `/mobile/delete-account` di Play Console saat aplikasi didaftarkan.
2. Sampaikan ke pembimbing baris §4.1.3 #8. Baris itu ditambahkan atas persetujuan pengguna setelah daftar tertutup M-02
   disetujui.
3. Selesaikan tahap konstruksi (Inkremen 5, §5):
   - skenario API di `scripts/load-test.mjs`;
   - persiapan rilis: ID paket dan kunci rilis (M-14), kebijakan privasi, dan Data Safety;
   - black-box testing seluruh fitur di staging dengan kasus `UJI-BLACKBOX.md`, termasuk uji di HP.
4. Masuk tahap penyerahan: serahkan APK ke hotel, lalu UAT di staging (§6). Rilis produksi menunggu cutover.
5. Buat host hotel staging (`RUNBOOK-STAGING.md` §7), supaya tautan situs hotel di aplikasi bisa dibuka dan ulasan yang
   tampil bisa dilihat di beranda hotel staging.
6. Minta hotel membuat client OAuth Web dan Android di project Google Cloud-nya (M-14), supaya login Google bisa diuji di
   HP.
7. Minta hotel meninjau jawaban FAQ Pusat Bantuan aplikasi; sebagian berasal dari aplikasi demo.

Uji akun di staging membaca kode dari log server, karena staging tidak mengirim email (`RUNBOOK-STAGING.md` §9). Uji
pembayaran lewat polling mengalihkan sementara Notify URL kanal yang dipakai di Back Office Doku ke alamat staging yang
dijawab 404, lalu mengembalikannya ke `/payments/doku/notification`.

---

## Lampiran A — Layar Flutter dan endpoint baru

| Layar | Endpoint |
| --- | --- |
| Splash, Welcome | `GET /health`, `GET /config` |
| Home | `GET /hotels`, `GET /rooms` |
| Hotel Detail, Gallery, Review | `GET /hotels/{id}`, `/gallery`, `/reviews`; `GET /packages`, `GET /promos` |
| Searching, Result | `GET /availability` |
| Room | `GET /rooms/{id}`, `GET /availability`, `GET /hotels/{id}/extrabed` |
| Package, Event, Promo (dan detailnya) | `GET /packages`, `/events`, `/promos` |
| Login | `POST /auth/login`, `POST /auth/google` |
| Register, OTP Verification | `POST /auth/register`, `/auth/register/verify`, `/auth/register/resend`; `GET /countries` |
| Reset Password, Cek Email, Input Reset | `POST /auth/forgot-password`, `/auth/reset-password` |
| Profile | `GET /me`, `GET /me/loyalty`, `POST /auth/logout` |
| Edit Profile | `PATCH /me`, `GET /countries`, `POST /me/email/verification`, `/me/email/verify` |
| Change Password | `PUT /me/password` |
| Checkout | `POST /bookings/quote` |
| Payment, Order Confirmation | `POST /bookings`, `GET /me/bookings/{code}/payment-status`, deep link dari `/mobile/return/{code}` |
| Booking, Booking Detail | `GET /me/bookings`, `/me/bookings/{code}`, `/invoice`; `POST /me/bookings/{code}/review` |
