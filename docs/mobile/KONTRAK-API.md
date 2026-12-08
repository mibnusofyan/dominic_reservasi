# Kontrak API Mobile — Dominic Groups

> **Status:** v1.5-draf, berlaku untuk `/api/mobile/v1` di project ini (Laravel 13); endpoint Inkremen 0–4 dan hapus
> akun Inkremen 5 sudah ada
> **Tanggal:** 8 Desember 2026
> **Acuan:** `docs/mobile/RENCANA-PENGEMBANGAN.md` (§4.1, §5)
>
> Kontrak ini merinci setiap field: tipe, sumber, dan aturannya. Bila berbeda dengan rencana, kontrak ini yang berlaku dan
> rencana ikut diperbarui. Konvensinya meneruskan kontrak API lama (`Dominic web app/docs/mobile-api/KONTRAK-API.md` v0.4
> §1), sehingga lapisan `ApiClient` aplikasi Flutter tetap terpakai.
>
> **Riwayat revisi**
> - v1.0-draf (30 November 2026): konvensi umum (§1) dan endpoint Inkremen 0 (§2).
> - v1.1-draf (30 November 2026): katalog Inkremen 1 (§3): hotel, kamar, ketersediaan, galeri, ulasan, extrabed, paket,
>   promo, dan acara.
> - v1.2-draf (1 Desember 2026): akun Inkremen 2 (§4): login email dan Google, pendaftaran dengan kode, lupa password,
>   profil, ganti password, verifikasi email, negara, dan tamu berulang. Perbedaan dengan kontrak lama pindah ke §5.
> - v1.2.1-draf (1 Desember 2026), dari uji staging: `PATCH`, `PUT`, dan `DELETE` lewat `POST` dengan
>   `X-HTTP-Method-Override` (§1.1), dan jawaban 401 karena token juga `Cache-Control: no-store`.
> - v1.3-draf (2 Desember 2026): pemesanan dan pembayaran Inkremen 3 (§5): quote, booking dengan `Idempotency-Key`,
>   riwayat, detail, status bayar, invoice, dan halaman kembali ke aplikasi. Perbedaan dengan kontrak lama pindah ke §6.
> - v1.4-draf (2 Desember 2026): ulasan Inkremen 4 (§6): `POST /me/bookings/{code}/review`, serta `reviewable` dan
>   `review` di BookingDetail. Perbedaan dengan kontrak lama pindah ke §7.
> - v1.5-draf (8 Desember 2026): hapus akun Inkremen 5 (§7, keputusan M-11): `DELETE /me`, `POST /me/deletion-code`, dan
>   halaman web `/mobile/delete-account`. Perbedaan dengan kontrak lama pindah ke §8.

---

## 1. Konvensi umum

### 1.1 Alamat dan bentuk jawaban

- **Alamat dasar:** `https://<host situs>/api/mobile/v1`. Lokal: `http://127.0.0.1:8010/api/mobile/v1`. API tidak bergantung
  pada nama host (hotel dipilih lewat parameter), jadi bisa dilayani di host situs grup.
- **Header permintaan:** `Accept: application/json`; `Accept-Language: id` atau `en` (§1.3); `Content-Type: application/json`
  untuk permintaan yang membawa isi; `Authorization: Bearer <token>` untuk endpoint ber-token (§4.1); `X-Api-Key` di
  staging (§1.5).
- **Metode:** `PATCH`, `PUT`, dan `DELETE` boleh dikirim sebagai `POST` dengan header `X-HTTP-Method-Override` berisi
  metodenya; Laravel merutekannya sebagai metode itu. Aplikasi selalu memakai cara ini, karena firewall sebagian host,
  termasuk staging, menolak ketiga metode itu dengan 403 sebelum sampai ke Laravel. Form situs memakai prinsip yang sama
  lewat isian `_method`. Tanpa header itu, `POST` ke alamat yang hanya menerima metode lain dijawab 405.
- **Berhasil:** `{ "data": …, "meta": { … } }`. `meta` selalu objek, `{}` bila kosong.
- **Galat:** `{ "error": { "code": "…", "message": "…", "fields": { … } } }`. `fields` hanya ada untuk galat validasi.
  Galat tertentu menambah data di objek `error` (disebut per endpoint). Aplikasi bercabang menurut `code`, bukan `message`;
  `message` boleh ditampilkan ke tamu.
- **JSON:** UTF-8; garis miring dan huruf non-ASCII ditulis apa adanya; angka pecahan tetap pecahan (`5.0`, bukan `5`).
- API tidak membuka sesi dan tidak mengirim cookie.

### 1.2 Tipe nilai

| Jenis | Aturan |
| --- | --- |
| ID | Integer, sama dengan primary key tabel |
| Uang | Integer rupiah tanpa desimal |
| Tanggal | `YYYY-MM-DD`, waktu hotel (WIB) |
| Waktu | ISO 8601 dengan zona, misalnya `2026-11-30T09:00:00+07:00` |
| Boolean | `true` atau `false` |
| Null | Field di objek selalu dikirim; nilai yang tidak ada bernilai `null`, bukan dihilangkan |
| Daftar | Selalu array, tidak pernah `null` (kosong = `[]`) |
| URL | Selalu absolut, dibentuk dari `MOBILE_SITE_URL` (config `mobile.site_url`) |

### 1.3 Bahasa

- `Accept-Language` memilih bahasa jawaban: teks dua bahasa hotel dan pesan galat. Bahasa yang didukung ada di
  `GET /config` (`locales`).
- Dicocokkan menurut bahasa utamanya dan urutan prioritas header: `en-US,en;q=0.9` berarti `en`, dan
  `fr-FR,fr;q=0.9,en;q=0.5` juga `en`.
- Tanpa header, atau tanpa bahasa yang didukung, dipakai bahasa bawaan situs (`APP_LOCALE`, Indonesia).
- Jawaban membawa `Content-Language` (bahasa yang dipakai) dan `Vary: Accept-Language`.

### 1.4 Kode galat

Kode di bawah berlaku di semua endpoint. Kode khusus ditambahkan di bagian endpoint yang memakainya.

| HTTP | `code` | Kapan |
| --- | --- | --- |
| 400 (atau status asli 4xx) | `BAD_REQUEST` | Galat permintaan lain yang tidak punya kode sendiri |
| 401 | `UNAUTHENTICATED` | Token tidak ada atau tidak berlaku. Aplikasi mengakhiri sesi |
| 403 | `ACCESS_KEY_INVALID` | Di staging, header `X-Api-Key` tidak ada atau salah (§1.5). Sengaja bukan 401, supaya aplikasi tidak mengakhiri sesi |
| 403 | `FORBIDDEN` | Akses ditolak |
| 404 | `NOT_FOUND` | Data tidak ada, atau alamat tidak dikenal di bawah `/api/mobile` |
| 405 | `METHOD_NOT_ALLOWED` | Metode HTTP salah; header `Allow` berisi metode yang benar |
| 422 | `VALIDATION_FAILED` | Isian tidak valid; `fields` berisi pesan per isian |
| 429 | `RATE_LIMITED` | Batas permintaan terlampaui; header `Retry-After` dalam detik |
| 500 | `SERVER_ERROR` | Kesalahan server, tanpa rincian internal |
| 503 | `MOBILE_API_DISABLED` | API mobile dimatikan (`MOBILE_API_ENABLED=false`) |
| 503 | `SERVICE_UNAVAILABLE` | Server dalam pemeliharaan |

Implementasi: `App\Http\Api\Mobile\Support\ErrorCode`, pesan di `lang/{id,en}/mobile.php`. Alamat yang tidak dikenal dan
metode yang salah dijawab sebelum middleware API berjalan, sehingga pesannya berbahasa bawaan dan tidak memeriksa kunci akses.

### 1.5 Akses dan batas permintaan

- **Saklar:** `MOBILE_API_ENABLED=false` membuat setiap endpoint menjawab 503 `MOBILE_API_DISABLED`.
- **Kunci akses staging:** bila `MOBILE_API_ACCESS_KEY` diisi, setiap request harus membawa header `X-Api-Key` dengan nilai
  yang sama; selain itu 403 `ACCESS_KEY_INVALID`. Di produksi tidak berlaku. Pengganti kata sandi situs, karena HTTP Basic
  memakai header `Authorization` yang sama dengan token Bearer.
- **Token:** Laravel Sanctum (guard `mobile`), dikirim sebagai `Authorization: Bearer <id>|<token>`. Sesi situs tidak
  pernah dipakai: member yang masuk di situs tetap 401 di API tanpa token. Token member yang sudah dihapus atau token yang
  kedaluwarsa ditolak. Penerbitan dan masa berlaku token: §4.1.
- **Batas:** 120 permintaan per menit per IP untuk semua endpoint (`mobile-read`). Endpoint akun (§4.5) dan pemesanan
  (§5.6) punya batas tambahan.

### 1.6 Contoh kontrak

- Tes `tests/Feature/Api/Mobile/ContractTest.php` mencocokkan jawaban dengan `tests/Fixtures/api/mobile/v1/<nama>.json`
  persis, sampai tipe nilainya. Waktu dibekukan pada 30 November 2026 09.00 WIB, `Accept-Language: id`, dan
  `MOBILE_SITE_URL=https://example.test`.
- Membuat ulang contoh setelah perubahan kontrak yang disengaja: `UPDATE_CONTRACT=1 php artisan test --filter=ContractTest`
  (PowerShell: `$env:UPDATE_CONTRACT=1; php artisan test --filter=ContractTest`).
- Aplikasi Flutter menyalin berkas yang sama ke `test/fixtures/api/` dengan `tool/sync_contract_fixtures.ps1`, lalu
  mendekodenya dengan mapper aplikasi. Perubahan kontrak memperbarui kedua repo bersamaan dan menaikkan versi dokumen ini.
- Contoh saat ini: `health`, `config`, `error-validation`, `error-not-found`, `error-unauthenticated`,
  `error-api-disabled`, `error-access-key-invalid`; katalog (§3): `hotels`, `hotel`, `gallery`, `reviews`, `extrabed`,
  `rooms`, `room`, `availability`, `packages`, `package`, `promos`, `promo`, `events`, `event`,
  `error-validation-availability`; akun (§4): `auth-session`, `pending-code`, `me`, `countries`, `loyalty`, `error-invalid-credentials`, `error-code-invalid`, `error-code-expired`, `error-rate-limited`,
  `error-validation-register`; pemesanan (§5): `quote`, `booking`, `bookings`, `payment-status`, `error-price-changed`,
  `error-room-unavailable`, `error-promo-code-rejected`, `error-email-not-verified`; ulasan (§6): `review`,
  `booking-reviewed`, `error-review-not-allowed`, `error-review-already-submitted`, `error-validation-review`; hapus akun
  (§7): `account-deleted`, `error-account-has-active-bookings`, `error-validation-delete-account`.
- Data katalog contoh ditulis `tests/Support/MobileCatalog.php` dengan id tetap; request contoh memakai alamat
  `http://localhost`, supaya alamat situs hotel di contoh tidak bergantung pada `APP_URL`. Member contoh ditulis
  `tests/Support/MobileAccount.php`; teks rahasia token di contoh diganti `<token>`, karena id token berganti setiap kali
  tes berjalan. Booking contoh dibuat lewat `POST /bookings` dengan Doku sandbox tiruan (`tests/Support/MobileBooking.php`),
  lalu kode acaknya diganti `DM-7K3QXM`. Untuk ulasan, booking itu dilunasi, waktu dimajukan ke 7 Desember 2026 (sehari
  setelah check-out), dan ulasannya mendapat id tetap 1002. Tanda tangan `invoice_url` dibuat dengan `APP_KEY`, yang
  berbeda di setiap lingkungan, jadi di contoh ditulis `<signature>`. Untuk hapus akun, booking contoh yang masih
  menunggu pembayaran itulah yang menahan penghapusan (409).

---

## 2. Endpoint Inkremen 0

### 2.1 `GET /health`

Status API dan waktu server, tanpa token. Aplikasi memakai `server_time` untuk menghitung sisa batas bayar tanpa
bergantung pada jam ponsel; endpoint ini juga uji asap setelah deploy.

| Field | Tipe | Aturan |
| --- | --- | --- |
| `status` | string | Selalu `"ok"` |
| `version` | string | Versi API, `"v1"` |
| `server_time` | waktu | Waktu server dalam zona hotel |

### 2.2 `GET /config`

Aturan situs yang juga diperiksa aplikasi sebelum mengirim formulir, tanpa token. Angkanya dibaca dari pengaturan situs,
jadi aplikasi tidak menyalinnya.

| Field | Tipe | Sumber |
| --- | --- | --- |
| `booking.max_nights` | int | `config('booking.max_nights')`, saat ini 7 |
| `booking.max_rooms` | int | `config('booking.max_rooms')`, saat ini 5 |
| `booking.max_guests` | int | `config('booking.max_guests')`, saat ini 10 |
| `booking.max_extrabeds` | int | `config('booking.max_extrabeds')`, saat ini 5 |
| `booking.max_special_request` | int | `config('booking.max_special_request')`, saat ini 500 karakter |
| `booking.max_review_comment` | int | `config('booking.max_review_comment')`, saat ini 2.000 karakter |
| `account.min_password_length` | int | `Member::MIN_PASSWORD_LENGTH`, saat ini 8 |
| `locales` | string[] | Kunci `config('site.locales')`: `["id", "en"]` |
| `privacy_policy_url` | string | Halaman kebijakan privasi situs (`/privacy-policy`) |

---

## 3. Endpoint Inkremen 1: katalog

Semua endpoint katalog tanpa token dan hanya membaca. Isinya sama dengan yang ditampilkan situs: kode API memanggil kelas
domain yang sama (`RoomListing`, `AvailabilitySearch`, `SearchOrder`, `ExtrabedStock`, `Member::publicName`) dan
memakai urutan halaman situs. Implementasi: `app/Http/Api/Mobile/Controllers/{Hotel,Room,Availability,Catalog}Controller`.

### 3.1 Aturan bersama

**Cakupan hotel (M-03, `HotelScope`).** Hotel aktif yang tidak dihapus, sama dengan pencarian situs. Bila `MOBILE_HOTELS`
diisi (kode hotel dipisah koma, misalnya `DM`), hanya hotel itu. Hotel di luar cakupan diperlakukan seperti tidak ada:

- `GET /hotels/{id}` dan sub-alamatnya, serta detail kamar, paket, promo, dan acara miliknya: 404 `NOT_FOUND`;
- filter `?hotel_id=` yang menyebutnya: 422 `VALIDATION_FAILED` di `fields.hotel_id`.

**ID di alamat** berupa bilangan bulat positif sampai sembilan digit. Nilai lain (`abc`, `0`, `01`) adalah alamat yang
tidak dikenal (404).

**Objek bersama**

| Objek | Bentuk | Aturan |
| --- | --- | --- |
| `Image` | `{ "thumb": string, "large": string }` | URL absolut. `thumb` sisi terpanjang 640 px, `large` 1.920 px, keduanya WebP; selama ukuran turunannya belum dibuat antrean, keduanya berkas asli. Gambar tunggal yang tidak ada bernilai `null`; daftar gambar yang kosong `[]` |
| `HotelRef` | `{ "id": int, "name": string }` | Rujukan singkat ke hotel |
| `RatingSummary` | `{ "average": number\|null, "count": int }` | Dari ulasan `published` saja. `average` dibulatkan satu desimal dan selalu angka pecahan (`5.0`); `null` bila `count` 0 |

**Teks.** Kolom yang diisi lewat editor sistem lama (deskripsi hotel, kamar, fasilitas, paket, promo, isi acara, alamat
hotel) dikirim sebagai teks biasa dengan aturan situs (`App\Support\PlainText`): tag HTML dibuang, entitas didekode,
akhir paragraf menjadi baris kosong, dan baris baru dipertahankan. Akhir baris selalu `\n`. `summary` adalah potongan
satu baris, paling panjang 140 karakter ditambah `...`. Teks kosong bernilai `null`.

**Daftar** tidak berhalaman, kecuali ulasan (§3.7), dan `meta`-nya `{}`, kecuali ketersediaan (§3.5).

### 3.2 `GET /hotels` dan `GET /hotels/{id}`

Daftar: hotel dalam cakupan, urut `id` seperti daftar hotel situs grup.

| Field | Tipe | Sumber dan aturan |
| --- | --- | --- |
| `id` | int | |
| `code` | string | Kode hotel, juga awalan kode booking (misalnya `DM`) |
| `name` | string | |
| `address` | string\|null | Teks biasa |
| `logo` | Image\|null | Koleksi `logo` |
| `cover_image` | Image\|null | Foto utama hotel (koleksi `landing`) |
| `rating` | RatingSummary | |
| `price_from` | int\|null | `nightly_price` termurah (§3.3) di antara kamar aktif; `null` bila tidak ada kamar berharga |

Detail menambah:

| Field | Tipe | Sumber dan aturan |
| --- | --- | --- |
| `description_title` | string\|null | Judul gambaran umum beranda hotel, dalam bahasa permintaan; bila terjemahannya kosong, bahasa lain yang ada |
| `description` | string\|null | Deskripsi gambaran umum, teks biasa, bahasa seperti di atas |
| `images` | Image[] | Foto gambaran umum (koleksi `overview`) |
| `facilities` | object[] | Fasilitas, urut `sort_order` lalu `id`: `id`, `name`, `description` (string\|null), `image` (Image\|null) |
| `contact.phone`, `contact.mobile`, `contact.email` | string\|null | Seperti di situs |
| `contact.whatsapp_url` | string\|null | `https://wa.me/<nomor internasional>` dari nomor ponsel hotel, seperti tombol WhatsApp situs |
| `contact.maps_url` | string\|null | Hanya alamat `http(s)` |
| `contact.website_url` | string\|null | Domain utama situs hotel, dengan skema dan port request; `null` bila hotel belum punya domain |
| `social_links` | object[] | `network` (`facebook`, `instagram`, `twitter`, `youtube`), `url`, `label` (string\|null), dalam urutan kaki situs; hanya alamat `http(s)` |
| `offers_pickup` | bool | Hotel menyediakan penjemputan |
| `rooms_count` | int | Jumlah kamar aktif |

Tidak pernah dikirim: email reservasi dan nomor WhatsApp petugas (internal), serta harga dan jatah extrabed bawaan.

### 3.3 `GET /rooms?hotel_id=`

Katalog kamar dari `RoomListing`, seperti daftar kamar situs: kamar aktif, tetap tampil walau jatahnya habis. Tanpa
`hotel_id`: kamar semua hotel dalam cakupan, urut hotel lalu urutan kamar (`sort_order`, `id`).

| Field | Tipe | Aturan |
| --- | --- | --- |
| `id` | int | |
| `hotel` | HotelRef | |
| `name` | string | Nama kamar, misalnya "Deluxe Double" |
| `type` | string | Tipe kamar, misalnya "Deluxe" |
| `capacity` | int | Tamu per kamar |
| `bed_type` | string | `double`, `twin`, atau `single` (hanya kamar lama) |
| `includes_breakfast`, `has_wifi`, `is_smoking`, `allows_extrabed` | bool | |
| `base_price` | int | Harga normal per malam |
| `image` | Image\|null | Foto pertama kamar |
| `nightly_price` | int | Tarif malam ini bila sudah diatur (lebih dari 0), selain itu `base_price` |

### 3.4 `GET /rooms/{id}`

Kamar katalog (§3.3), ditambah `description` (string\|null) dan `images` (Image[], semua foto dalam urutan tampil;
`image` sama dengan `images[0]`). Kamar nonaktif atau dihapus: 404.

### 3.5 `GET /availability?hotel_id&check_in&check_out&rooms&guests&sort`

| Parameter | Aturan |
| --- | --- |
| `check_in` | Wajib, `YYYY-MM-DD`, hari ini atau sesudahnya |
| `check_out` | Wajib, `YYYY-MM-DD`, setelah `check_in`, paling lama `booking.max_nights` malam (7) |
| `rooms` | Wajib, 1 sampai `booking.max_rooms` (5) |
| `guests` | Wajib, 1 sampai `booking.max_guests` (10) |
| `sort` | Opsional: `recommended` (bawaan, urutan hotel), `price_asc`, `price_desc` |
| `hotel_id` | Opsional; tanpa nilai, semua hotel dalam cakupan |

Alurnya sama dengan pencarian situs: `RoomListing::searchable` → `AvailabilitySearch::forRooms` → `SearchOrder::apply`.
Kamar yang tersedia selalu di atas; di antara kamar yang tersedia urutannya menurut `sort`, selebihnya urutan hotel.
Tanpa `hotel_id`, situs grup menyembunyikan hotel tanpa domain (kamarnya tidak bisa ditautkan); API tidak, karena
aplikasi tidak memerlukan tautan.

Setiap item adalah kamar §3.3 **tanpa** `nightly_price`, ditambah:

| Field | Tipe | Aturan |
| --- | --- | --- |
| `status` | string | `available`; `rate_not_set` (ada malam tanpa tarif atau bertarif 0); `sold_out` (ada malam yang sisanya kurang dari `rooms`); `too_small` (`capacity × rooms < guests`). Bila beberapa berlaku, yang paling awal di daftar ini |
| `units_left` | int | Sisa terkecil di antara semua malam; malam tanpa tarif bersisa 0. Terjual = booking `pending` dan `paid` |
| `subtotal` | int\|null | Harga semua malam × `rooms`; `null` bila `rate_not_set` |
| `normal_subtotal` | int | `base_price × malam × rooms`; aplikasi mencoretnya bila lebih besar dari `subtotal`, seperti situs |
| `average_nightly_price` | int\|null | Harga semua malam untuk satu kamar dibagi jumlah malam, dibulatkan |
| `minimum_rooms` | int | Jumlah kamar paling sedikit untuk semua tamu; dipakai pesan `too_small` |

`meta`: `hotel_id` (int\|null), `check_in`, `check_out`, `nights`, `rooms`, `guests`, `sort`.

Galat validasi memakai pesan per isian dalam bahasa permintaan, misalnya "Tanggal check-in sudah lewat." dan "Lama
menginap paling lama 7 malam." (contoh `error-validation-availability`).

### 3.6 `GET /hotels/{id}/gallery`

Kategori utama hotel urut `sort_order` lalu `id`, masing-masing dengan foto miliknya lebih dulu, lalu foto setiap
subkategorinya menurut urutan subkategori, seperti halaman galeri situs. Foto urut `sort_order` lalu `id`. Kategori tanpa
foto, dan foto tanpa gambar, tidak dikirim.

| Field | Tipe | Aturan |
| --- | --- | --- |
| `id`, `name` | int, string | Kategori utama |
| `photos[].id`, `photos[].title` | int, string | |
| `photos[].subcategory` | string\|null | Nama subkategori; `null` untuk foto milik kategori utama |
| `photos[].image` | Image | |

### 3.7 `GET /hotels/{id}/reviews?page&per_page`

Ulasan `published`, terbaru lebih dulu (`id` menurun) seperti beranda situs. `page` mulai 1; `per_page` 1–50, bawaan 20.

| Field | Tipe | Aturan |
| --- | --- | --- |
| `id` | int | |
| `reviewer_name` | string | `Member::publicName()`: nama depan dan inisial nama belakang ("Rina W."); "Tamu"/"Guest" bila tanpa nama |
| `rating` | int | 1–5 |
| `comment` | string\|null | |
| `stay_month` | string | Bulan check-in booking yang diulas, `YYYY-MM`; tanggalnya tidak dikirim, seperti situs |
| `reply` | string\|null | Balasan hotel |
| `replied_at` | waktu\|null | `null` bila belum dibalas |

`meta`: `page`, `per_page`, `total`, `last_page`, `rating` (RatingSummary).

### 3.8 `GET /hotels/{id}/extrabed?check_in&check_out`

Harga dan sisa extrabed hotel untuk satu masa menginap, dari `ExtrabedStock`. Extrabed dihitung per booking, bukan per
kamar; aplikasi menawarkannya hanya untuk kamar dengan `allows_extrabed`. `check_in` dan `check_out` mengikuti §3.5.

| Field | Tipe | Aturan |
| --- | --- | --- |
| `check_in`, `check_out` | tanggal | |
| `nights` | int | |
| `available` | bool | Setiap malam bertarif lebih dari 0 dan sisanya paling sedikit 1 |
| `units_left` | int | Sisa terkecil di antara semua malam (jatah − extrabed booking `pending`/`paid`); 0 bila ada malam tanpa tarif |
| `max_quantity` | int | `min(units_left, booking.max_extrabeds)` bila `available`, selain itu 0 |
| `price_per_unit` | int\|null | Harga satu extrabed untuk seluruh masa menginap; `null` bila ada malam tanpa tarif |
| `nightly_prices` | object[] | Per malam: `date`, `price` (int\|null) |

### 3.9 `GET /packages`, `GET /packages/{id}`, `GET /promos`, `GET /promos/{id}`

Paket dan promo yang ditampilkan hotel (promo di sini bukan kode promo). Daftar: `?hotel_id=` opsional, urut hotel lalu
`sort_order` dan `id`, seperti halaman paket dan promo situs.

| Field | Tipe | Aturan |
| --- | --- | --- |
| `id` | int | Id paket dan id promo terpisah: id paket di `/promos/{id}` adalah 404 |
| `hotel` | HotelRef | |
| `name` | string | |
| `summary` | string\|null | §3.1 |
| `description` | string\|null | Teks biasa |
| `image` | Image\|null | |

Hotel tidak menyimpan harga paket, jadi API tidak mengirimnya.

### 3.10 `GET /events`, `GET /events/{id}`

Acara dan berita hotel, seperti halaman acara situs: tanggal mulai terbaru lebih dulu, acara tanpa tanggal di akhir, lalu
`id` menurun. Acara yang sudah lewat tetap dikirim. `?hotel_id=` opsional.

| Field | Tipe | Aturan |
| --- | --- | --- |
| `id` | int | |
| `hotel` | HotelRef | |
| `title` | string | |
| `starts_on`, `ends_on` | tanggal\|null | |
| `summary` | string\|null | §3.1 |
| `description` | string\|null | Isi acara, teks biasa |
| `image` | Image\|null | |

---

## 4. Endpoint Inkremen 2: akun dan profil

Akun aplikasi adalah akun member situs: tabel `members`, provider `members` (yang juga menerima password MD5 sistem lama),
dan `GoogleSignIn` yang sama. Akun yang dibuat di aplikasi bisa masuk di situs, dan sebaliknya. Pesan galat yang juga
muncul di situs memakai teks situs (`lang/{id,en}/site.php`).

### 4.1 Token dan perangkat

- Login, login Google, dan verifikasi pendaftaran menerbitkan token Sanctum (guard `mobile`) untuk satu perangkat. Endpoint
  ber-token membawa `Authorization: Bearer <token>`; server hanya menyimpan hash SHA-256-nya.
- `device_id` dibuat aplikasi sekali per pemasangan (UUID v4) dan disimpan di penyimpanan aman: 8–64 karakter
  `A–Z a–z 0–9 . _ : -`. Nama token sama dengan `device_id`, dan setiap member hanya punya satu token per perangkat: login
  ulang dari perangkat yang sama menghapus token lama perangkat itu (keputusan M-08). `device_name` kontrak lama tidak
  dipakai lagi; bila dikirim, diabaikan.
- Token berlaku 30 hari sejak diterbitkan (`expires_at`) dan ditolak bila 14 hari tidak dipakai. Masa idle dihitung dari
  waktu pemakaian terakhir, yang dicatat setiap permintaan ber-token. Token kedaluwarsa dihapus terjadwal
  (`sanctum:prune-expired`).
- 401 `UNAUTHENTICATED` berarti token tidak ada, salah, dicabut, kedaluwarsa, lewat batas idle, atau membernya sudah dihapus.
  Aplikasi menghapus token dan meminta login ulang.
- Endpoint di bagian ini mengirim `Cache-Control: no-store, private`, kecuali `GET /countries`, termasuk jawaban galatnya
  dan 401 karena token tidak ada atau tidak sah.

### 4.2 Objek

**Member**

| Field | Tipe | Sumber | Aturan |
| --- | --- | --- | --- |
| `id` | int | `members.id` | |
| `email` | string\|null | `members.email` | Huruf kecil. `null` hanya untuk member lama tanpa email. Hanya dibaca: diganti lewat situs, karena alamat baru harus dikonfirmasi lewat tautan |
| `email_verified` | bool | `email_verified_at` terisi | Booking membutuhkan `true` (Inkremen 3); verifikasi lewat §4.4.8 |
| `first_name` | string\|null | `members.first_name` | |
| `last_name` | string\|null | `members.last_name` | |
| `phone` | string\|null | `members.phone` | Seperti ditulis member |
| `country` | Country\|null | `members.country_id` | |
| `accepts_marketing` | bool | `members.accepts_marketing` | Bersedia menerima email promosi |
| `has_password` | bool | `Member::hasPassword()` | `false` untuk akun yang selama ini hanya masuk lewat Google |
| `google_linked` | bool | `member_social_accounts` | Akun Google sudah tertaut |
| `member_since` | tanggal\|null | `members.joined_at` | |

Tidak pernah dikirim: password dan hash MD5-nya, `remember_token`, `avatar_url`, `created_by_hotel_id`.

**Country:** `id` (int), `iso2` (string, misalnya `"ID"`), `name` (string, nama bahasa Inggris seperti di situs),
`phone_code` (string, misalnya `"+62"`).

**AuthSession:** `token` (string, dikirim apa adanya), `token_type` (`"Bearer"`), `expires_at` (waktu), `member` (Member).

**PendingCode** (kode dikirim ke email): `email` (huruf kecil), `expires_at` (waktu kode berakhir), `resend_available_at`
(waktu kode baru paling cepat boleh diminta).

**Loyalty** (diskon tamu berulang, keputusan M-01)

| Field | Tipe | Aturan |
| --- | --- | --- |
| `paid_stays` | int | Menginap lunas yang tanggal check-out-nya sudah lewat, di semua hotel (`Discounts::paidStays`) |
| `tier` | LoyaltyTier\|null | Tingkat yang berlaku: tingkat aktif dengan `min_paid_stays` terbesar yang sudah tercapai, sama dengan yang dipakai quote booking |
| `next_tier` | LoyaltyTier\|null | Tingkat aktif berikutnya: `min_paid_stays` terkecil yang belum tercapai |
| `stays_to_next_tier` | int\|null | `next_tier.min_paid_stays − paid_stays`; `null` tanpa tingkat berikutnya |

**LoyaltyTier:** `min_paid_stays` (int), `discount_percent` (int), `max_discount` (int rupiah, atau `null` bila tanpa
batas).

### 4.3 Daftar endpoint

| Endpoint | Token | Isi | Berhasil | Galat khusus |
| --- | --- | --- | --- | --- |
| `POST /auth/login` | — | `email`, `password`, `device_id` | 200 AuthSession | 401 `INVALID_CREDENTIALS` |
| `POST /auth/google` | — | `id_token`, `device_id` | 200 AuthSession; 201 bila member baru dibuat. `meta.new_member` (bool) | 401 `GOOGLE_TOKEN_INVALID`; 403 `GOOGLE_EMAIL_UNVERIFIED`, `ACCOUNT_UNAVAILABLE`; 502 `PROVIDER_UNAVAILABLE`; 503 `SERVICE_UNAVAILABLE` |
| `POST /auth/register` | — | `first_name`, `last_name`?, `email`, `phone`?, `country_id`, `password`, `password_confirmation`, `privacy`, `accepts_marketing`? | 202 PendingCode | 429 |
| `POST /auth/register/verify` | — | `email`, `code`, `device_id` | 201 AuthSession | 422 `CODE_INVALID`, `CODE_EXPIRED` |
| `POST /auth/register/resend` | — | `email` | 202 PendingCode | 422 `CODE_EXPIRED`; 429 |
| `POST /auth/forgot-password` | — | `email` | 202 PendingCode | 429 |
| `POST /auth/reset-password` | — | `email`, `code`, `password`, `password_confirmation` | 200, `data: null` | 422 `CODE_INVALID`, `CODE_EXPIRED` |
| `GET /countries` | — | — | 200 Country[] urut nama; `meta.default_country_id` (Indonesia, pilihan awal form situs) | — |
| `POST /auth/logout` | ya | — | 200, `data: null` | — |
| `GET /me` | ya | — | 200 Member | — |
| `PATCH /me` | ya | `first_name`?, `last_name`?, `phone`?, `country_id`?, `accepts_marketing`? | 200 Member | — |
| `PUT /me/password` | ya | `current_password` (bila `has_password`), `password`, `password_confirmation` | 200 Member | 422 `fields.current_password` |
| `POST /me/email/verification` | ya | — | 202 PendingCode | 409 `EMAIL_ALREADY_VERIFIED`; 429 |
| `POST /me/email/verify` | ya | `code` | 200 Member | 422 `CODE_INVALID`, `CODE_EXPIRED` |
| `GET /me/loyalty` | ya | — | 200 Loyalty | — |

Aturan isian sama dengan form situs dan kolom `members`:
- `email` ≤ 150 karakter; `first_name` ≤ 50; `last_name` ≤ 100.
- `phone` ≤ 20 karakter dengan pola `Member::PHONE_PATTERN`: angka, boleh diawali `+`, dengan spasi dan `( ) . -`, minimal 7
  karakter. Booking (Inkremen 3) menambah syarat minimal 11 digit, seperti checkout situs.
- Password baru minimal `account.min_password_length` (§2.2) dan sama dengan `password_confirmation`. Saat login panjangnya
  tidak diperiksa.
- `privacy` harus disetujui (`true`); `accepts_marketing` boolean; `country_id` harus ada di `GET /countries`.
- `code` tepat 6 angka.
- Spasi di awal dan akhir dibuang, dan isian kosong dibaca sebagai tidak diisi. Galat isian: 422 `VALIDATION_FAILED`.

### 4.4 Aturan per alur

**4.4.1 Login email**
- Email dicocokkan tanpa membedakan huruf besar kecil.
- Email tidak terdaftar, password salah, akun tanpa password (hanya Google), dan akun yang dihapus mendapat jawaban yang
  sama persis: 401 `INVALID_CREDENTIALS`, dengan pesan halaman masuk situs.
- Password MD5 dari sistem lama diterima lalu langsung di-hash ulang, sama dengan login situs (`MemberUserProvider`).
- Email yang belum terverifikasi tetap bisa masuk, seperti di situs; aplikasi membaca `email_verified`.

**4.4.2 Login Google**
- `id_token` dari Google Sign-In diverifikasi dengan kunci publik Google: tanda tangan RS256, `aud` salah satu
  `MOBILE_GOOGLE_CLIENT_IDS` (bawaannya `GOOGLE_CLIENT_ID` situs), `iss`, masa berlaku dengan toleransi 60 detik, dan `sub`.
  Karena itu `serverClientId` di aplikasi adalah client OAuth "Web" situs. Kunci disimpan sesuai `Cache-Control` Google;
  `kid` yang belum dikenal memicu pengambilan ulang, paling sering sekali per menit.
- Akun ditentukan `GoogleSignIn::resolve`, sama dengan login Google situs: ID Google yang sudah tertaut, lalu member dengan
  email sama yang sudah diverifikasi Google (password member yang belum terverifikasi dihapus), lalu member baru yang
  emailnya terverifikasi, tanpa password dan negara, dengan `accepts_marketing = false`.
- Gagal: token tidak sah → 401 `GOOGLE_TOKEN_INVALID`; email Google belum diverifikasi Google dan ID-nya belum tertaut →
  403 `GOOGLE_EMAIL_UNVERIFIED`; member yang cocok sudah dihapus → 403 `ACCOUNT_UNAVAILABLE`. Kunci publik Google tidak bisa
  diambil → 502 `PROVIDER_UNAVAILABLE`; client ID belum diatur → 503 `SERVICE_UNAVAILABLE`.

**4.4.3 Pendaftaran (keputusan M-05)**
- Jawabannya selalu 202 PendingCode, apa pun keadaan emailnya, supaya tidak bisa dipakai menebak email member. Password
  di-hash di setiap jalur, supaya lama prosesnya juga tidak membedakan.
  - Email baru: member dibuat dengan data form (belum terverifikasi), lalu kode dikirim.
  - Email terdaftar yang sudah terverifikasi: pemiliknya menerima email "sudah terdaftar" situs, berisi tautan masuk dan
    lupa password. Tidak ada kode.
  - Email terdaftar yang belum terverifikasi: kode dikirim. Data dan password member belum diubah.
  - Email milik akun yang dihapus: tidak ada yang dikirim.
- `POST /auth/register/verify` dengan kode yang benar: password dari pendaftaran yang kodenya dibuktikan menjadi password
  member, MD5 lama dihapus, email terverifikasi, semua token lain dan sesi "ingat saya" situs diakhiri, lalu perangkat ini
  masuk (201). Seperti `GoogleSignIn`, password yang belum terbukti milik pemilik email tidak dipertahankan.
- Email yang tidak menerima kode tetap dijawab seperti kode yang salah (`CODE_INVALID`, lalu `CODE_EXPIRED` setelah 5 kali
  atau 30 menit), supaya langkah verifikasi juga tidak membedakan email.
- `POST /auth/register/resend` mengirim kode baru untuk pendaftaran terakhir email itu dalam 24 jam, dengan password
  pendaftaran tersebut; email terverifikasi menerima email "sudah terdaftar" lagi. Tanpa pendaftaran dalam 24 jam: 422
  `CODE_EXPIRED`, dan aplikasi kembali ke form daftar.

**4.4.4 Kode email**
- 6 angka, berlaku 30 menit, maksimal 5 percobaan. Percobaan salah pertama sampai keempat mendapat `CODE_INVALID`; yang
  kelima menghabiskan kode dan mendapat `CODE_EXPIRED`, begitu pula percobaan sesudahnya, termasuk dengan kode yang benar.
- Kode baru untuk tujuan dan email yang sama paling cepat 60 detik setelah kode sebelumnya (429 `RATE_LIMITED` dengan
  `Retry-After`). Kode lama tidak berlaku lagi begitu kode baru dibuat.
- Tujuan kode: daftar, reset password, verifikasi email, dan hapus akun (§7); kode satu tujuan tidak berlaku untuk tujuan
  lain.
- Disimpan sebagai HMAC dengan `APP_KEY` dan tidak pernah dicatat di log. Email dikirim lewat antrean dalam bahasa
  permintaan, dengan muatan antrean terenkripsi.

**4.4.5 Lupa dan reset password (keputusan M-06)**
- `POST /auth/forgot-password` selalu 202 PendingCode; kode hanya dikirim bila email dipakai member yang tidak dihapus.
  Jeda 60 detik berlaku untuk semua email.
- `POST /auth/reset-password` dengan kode yang benar: password baru disimpan, MD5 lama dihapus, sesi "ingat saya" situs
  diakhiri, email ditandai terverifikasi (kodenya dikirim ke email itu), dan semua token member dihapus. Tidak otomatis
  masuk: aplikasi kembali ke Login.
- Akun Google tanpa password juga bisa membuat password lewat alur ini.

**4.4.6 Profil**
- `PATCH /me` hanya mengubah isian yang dikirim. `last_name` dan `phone` yang kosong (`""` atau `null`) mengosongkan
  isian itu; `first_name` dan `country_id` tidak bisa dikosongkan. Isian lain, termasuk `email`, diabaikan.

**4.4.7 Ganti password**
- Member yang punya password mengirim `current_password` yang benar (password MD5 lama juga diterima); salah → 422
  `fields.current_password`. Member tanpa password (hanya Google) membuat password pertamanya tanpa `current_password`,
  seperti di profil situs.
- Token perangkat lain dihapus dan sesi "ingat saya" situs diakhiri; token yang sedang dipakai tetap berlaku.

**4.4.8 Verifikasi email**
- Untuk member yang masuk sebelum memverifikasi emailnya, misalnya yang mendaftar di situs. `POST /me/email/verification`
  mengirim kode ke email member; `POST /me/email/verify` dengan kode yang benar menandai email terverifikasi.
- Email yang sudah terverifikasi → 409 `EMAIL_ALREADY_VERIFIED`; member tanpa email → 422 `fields.email`.

**4.4.9 Logout:** menghapus token perangkat ini saja.

### 4.5 Batas permintaan

| Pembatas | Endpoint | Batas |
| --- | --- | --- |
| `mobile-auth` | login, Google, verifikasi pendaftaran, reset password, ganti password, verifikasi email, hapus akun (§7) | 5 per menit per (endpoint, email atau member, IP) dan 20 per jam per (endpoint, IP) |
| `mobile-code` | daftar, kirim ulang, lupa password, minta kode verifikasi email, minta kode hapus akun (§7) | 5 per jam per (endpoint, email atau member) dan 20 per jam per (endpoint, IP), ditambah jeda 60 detik antar kode (§4.4.4) |

Semua tetap juga terkena `mobile-read` (§1.5). Lewat batas: 429 `RATE_LIMITED` dengan `Retry-After` (detik).

### 4.6 Kode galat akun

| HTTP | `code` | Kapan |
| --- | --- | --- |
| 401 | `INVALID_CREDENTIALS` | Email atau password salah (§4.4.1) |
| 401 | `GOOGLE_TOKEN_INVALID` | ID token Google tidak sah, kedaluwarsa, atau untuk aplikasi lain |
| 403 | `GOOGLE_EMAIL_UNVERIFIED` | Email akun Google belum diverifikasi Google dan belum tertaut ke member |
| 403 | `ACCOUNT_UNAVAILABLE` | Member yang terhubung dengan akun Google itu sudah dihapus |
| 409 | `EMAIL_ALREADY_VERIFIED` | Meminta kode verifikasi untuk email yang sudah terverifikasi |
| 422 | `CODE_INVALID` | Kode salah; `fields.code` berisi pesan |
| 422 | `CODE_EXPIRED` | Tidak ada kode yang berlaku: kedaluwarsa, sudah dipakai, percobaan habis, digantikan kode baru, atau tidak pernah diminta |
| 502 | `PROVIDER_UNAVAILABLE` | Kunci publik Google tidak bisa diambil |

---

## 5. Endpoint Inkremen 3: pemesanan dan pembayaran

Alurnya sama dengan checkout situs (`CheckoutController`): `Quoter` untuk rincian harga, `PlaceBooking` untuk booking dan
tagihannya, lalu notifikasi Doku serta jadwal `payments:reconcile` dan `bookings:expire` untuk pelunasan dan kedaluwarsa.
Booking aplikasi masuk ke tabel yang sama dengan `source = mobile`, jadi tampil di panel admin, ekspor, email, kuota kode
promo, dan hitungan tamu berulang seperti booking situs. Semua endpoint di bagian ini ber-token (§4.1) dan menjawab
`Cache-Control: no-store, private`.

Alur di aplikasi:
1. Checkout memanggil `POST /bookings/quote` setiap kali isiannya berubah (extrabed, kode promo) dan menampilkan rinciannya.
2. Tombol pesan memanggil `POST /bookings` dengan `expected_amount` berisi `amount_due` quote yang ditampilkan dan header
   `Idempotency-Key` (UUID baru untuk setiap pesanan, dipakai lagi bila permintaan yang sama dikirim ulang).
3. Aplikasi membuka `payment_url` (Custom Tabs); metode bayar dipilih di halaman Doku (M-04). Setelah membayar, Doku membuka
   `/mobile/return/{code}`, yang punya tombol ke `dominic://bookings/{code}` (M-09; §5.4).
4. Saat aplikasi aktif lagi, aplikasi memanggil `GET /me/bookings/{code}/payment-status` sampai status bukan
   `awaiting_payment` (§5.6).

### 5.1 Objek

**Quote** (`POST /bookings/quote`; juga `error.quote` pada `PRICE_CHANGED` dan `PROMO_CODE_REJECTED`)

| Field | Tipe | Aturan |
| --- | --- | --- |
| `hotel` | `{id, name}` | |
| `room` | `{id, name, bed_type, image}` | `image` Image\|null (§3.1) |
| `check_in`, `check_out` | tanggal | |
| `nights`, `rooms`, `guests` | int | |
| `bookable` | bool | `true` bila `problem` null |
| `problem` | string\|null | Alasan tidak bisa dipesan, yang paling awal di daftar ini: `rate_not_set`, `sold_out`, `too_small` (ketersediaan kamar, §3.5), `extrabed_not_allowed`, `extrabed_unavailable` |
| `availability_status` | string | Status ketersediaan kamar (§3.5) |
| `units_left` | int | §3.5 |
| `nightly_prices` | object[] | Per malam: `date`, `price` (int\|null; harga satu kamar) |
| `room_subtotal` | int | Harga semua malam × `rooms`; 0 bila `rate_not_set` |
| `extrabed` | object | `allowed` (kamar mengizinkan extrabed); `quantity` (yang diminta); `max_quantity` (`min(sisa, booking.max_extrabeds)` bila diizinkan, setiap malam berharga, dan sisanya ada; selain itu 0); `price_per_unit` (int\|null; satu extrabed untuk seluruh masa menginap); `nightly_prices`; `total` (`price_per_unit × quantity`) |
| `promo` | object\|null | Null bila tanpa `promo_code`. `code` (bentuk baku, huruf besar); `valid`; `applied` (potongan ini yang dipakai); `problem` (§5.2); `message` (penjelasan untuk tamu, atau null); `amount` (potongan bila `valid`) |
| `loyalty` | object | Tamu berulang: `paid_stays` (menginap lunas yang check-out-nya sudah lewat, semua hotel); `percent` (int\|null; tingkat yang berlaku); `amount` |
| `discount` | object\|null | Potongan yang dipakai: `type` (`promo_code` atau `loyalty`), `label`, `amount`, `percent` (int\|null) |
| `subtotal` | int | `room_subtotal` + `extrabed.total`; dasar potongan |
| `discount_total` | int | |
| `total` | int | `subtotal` − `discount_total` |
| `fee` | int | Biaya admin akun Doku hotel |
| `amount_due` | int | `total` + `fee`; yang ditagih, dan yang dikirim kembali sebagai `expected_amount` |
| `payment_due_minutes` | int | Batas bayar sejak booking dibuat |
| `pickup_available` | bool | Hotel menyediakan penjemputan |

Bila `bookable` false, tagihannya tidak bisa dipakai untuk memesan.

**Booking** (item `GET /me/bookings`)

| Field | Tipe | Aturan |
| --- | --- | --- |
| `code` | string | Kode booking, misalnya `DM-7K3QXM` |
| `source` | string | `web` (situs, termasuk impor sistem lama) atau `mobile` |
| `status` | string | Tabel status di bawah |
| `hotel` | `{id, name}` | |
| `room` | `{id, name, bed_type}`\|null | Salinan saat booking (kamar pertama); `id` dan `bed_type` bisa null untuk booking impor |
| `image` | Image\|null | Gambar pertama kamar itu, bila kamarnya masih ada |
| `check_in`, `check_out` | tanggal | |
| `nights`, `rooms`, `guests` | int | |
| `amount_due` | int | `total` + `fee` |
| `expires_at` | waktu\|null | Batas bayar |
| `created_at` | waktu | |

**BookingDetail** (`POST /bookings`, `GET /me/bookings/{code}`): Booking ditambah

| Field | Tipe | Aturan |
| --- | --- | --- |
| `guest_name`, `guest_email`, `guest_phone` | string\|null | Salinan saat booking |
| `extrabeds` | int | |
| `pickup_point` | string\|null | `station` atau `terminal` |
| `special_request` | string\|null | |
| `nightly_prices` | object[] | Harga satu kamar per malam saat booking: `date`, `price` |
| `room_subtotal`, `extrabed_total`, `discount_total`, `total`, `fee` | int | Rumusnya sama dengan Quote |
| `discount` | `{type, label, amount}`\|null | `type` juga bisa `legacy_voucher` untuk booking impor; `label` seperti di invoice |
| `payment_url` | string\|null | Hanya saat `awaiting_payment` |
| `invoice_url` | string\|null | Hanya saat `paid` dan `completed`: invoice PDF untuk dibuka di browser, bertanda tangan dan berlaku 30 menit (§5.5) |
| `paid_at`, `cancelled_at` | waktu\|null | |
| `payment_received_after_close` | bool | Doku menerima pembayaran setelah tagihannya ditutup atau dengan nominal lain. Statusnya tidak berubah, jadi aplikasi meminta tamu menghubungi hotel |
| `reviewable` | bool | Sejak v1.4: booking ini bisa diulas sekarang (§6.1) |
| `review` | MyReview\|null | Sejak v1.4: ulasan member untuk booking ini, apa pun status moderasinya (§6.1) |

**Status booking** (rencana §4.1.6)

| `status` | Dari `bookings.status` | Arti untuk aplikasi |
| --- | --- | --- |
| `awaiting_payment` | `pending`, sebelum `expires_at` | Tampilkan tombol bayar |
| `expired` | `expired`, atau `pending` yang sudah lewat `expires_at` sebelum `bookings:expire` berjalan | Tidak bisa dibayar lagi |
| `paid` | `paid`, check-out hari ini atau sesudahnya | Lunas; invoice tersedia |
| `completed` | `paid`, check-out sudah lewat | Lunas; invoice tersedia |
| `failed` | `failed` | Tagihan gagal dibuat atau pembayaran digagalkan |
| `cancelled` | `cancelled` | Dibatalkan staf hotel |

**PaymentStatus**: `code`, `status`, `payment_url` (string\|null), `expires_at`, `paid_at`.

### 5.2 `POST /bookings/quote`

| Isian | Aturan |
| --- | --- |
| `room_id` | Wajib; kamar aktif di hotel dalam cakupan (M-03), selain itu 422 `fields.room_id` |
| `check_in`, `check_out`, `rooms`, `guests` | Seperti §3.5 |
| `extrabeds` | Opsional, 0 sampai `booking.max_extrabeds` (5); bawaan 0 |
| `promo_code` | Opsional, paling panjang 30 karakter; dibaca huruf besar tanpa spasi (`PromoCode::normalize`) |

Jawaban 200 Quote, juga untuk kamar yang tidak bisa dipesan (`problem`), seperti halaman checkout situs. Hanya membaca.

Alasan kode promo ditolak (`promo.problem`): `not_found` (tidak ada atau nonaktif), `wrong_hotel`, `not_started`, `ended`,
`min_spend`, `too_large` (potongan menghabiskan subtotal), `quota_reached`, `already_used`. Potongannya kode promo atau
diskon tamu berulang, yang lebih besar (sama besar: tamu berulang), tidak digabung. Kode yang berlaku tetapi kalah besar
mendapat `valid` true, `applied` false, dan `message` yang menjelaskannya.

### 5.3 `POST /bookings`

Header `Idempotency-Key` wajib. Isiannya semua isian §5.2, ditambah:

| Isian | Aturan |
| --- | --- |
| `expected_amount` | Wajib, int ≥ 0: `amount_due` quote yang ditampilkan |
| `guest_name` | Wajib, paling panjang 150 |
| `phone` | Wajib, pola telepon situs, paling panjang 20, minimal 11 digit |
| `pickup_point` | Opsional, `station` atau `terminal`; diabaikan bila hotel tidak menyediakan penjemputan |
| `special_request` | Opsional, paling panjang `booking.max_special_request` (500) |

Jawaban 201 BookingDetail dengan `status` `awaiting_payment` dan `payment_url`.

- Email member harus terverifikasi (403 `EMAIL_NOT_VERIFIED`); aplikasi menawarkan verifikasi email (§4.4.8).
- Harga dihitung ulang setelah stok dikunci. Bila `amount_due` yang baru berbeda dari `expected_amount`: 409
  `PRICE_CHANGED` dengan `error.quote`, dan aplikasi menampilkan rincian baru untuk dikonfirmasi.
- Kamar atau extrabed habis di antara quote dan pesan: 409 `ROOM_UNAVAILABLE` (`error.availability_status`) atau
  `EXTRABED_UNAVAILABLE`. Extrabed untuk kamar yang tidak mengizinkannya: 422 `EXTRABED_NOT_ALLOWED`.
- Kode promo yang tidak bisa dipakai saat pesan: 422 `PROMO_CODE_REJECTED` dengan `error.promo_problem` (§5.2),
  `error.quote`, dan `message` penjelasannya.
- Telepon disalin ke profil member yang belum punya telepon, seperti situs. Email konfirmasi dikirim seperti booking situs.
- Tagihan dibuat setelah booking tersimpan. Bila penyedia pembayaran gagal, booking ditandai `failed` (stoknya kembali) dan
  jawabannya 502 `PAYMENT_PROVIDER_UNAVAILABLE`; permintaan yang sama boleh dikirim lagi dengan kunci yang sama. Bila
  pembayaran hotel belum diatur: 503 `PAYMENT_NOT_CONFIGURED`, tanpa booking.

**Idempotensi** (`Idempotency-Key`):
- Kunci dan isi yang sama mengembalikan jawaban pertama apa adanya, dengan header `Idempotent-Replayed: true`, tanpa booking
  kedua.
- Kunci sama dengan isi berbeda: 422 `IDEMPOTENCY_KEY_REUSED`. Permintaan pertama belum selesai: 409 `REQUEST_IN_PROGRESS`;
  permintaan yang lima menit belum selesai dianggap terhenti.
- Jawaban galat tidak disimpan, jadi isian yang diperbaiki boleh memakai kunci yang sama. Kunci berlaku per member dan
  dihapus setelah 24 jam.
- Tanpa header, atau bukan UUID: 422 `VALIDATION_FAILED` dengan `fields.idempotency_key`.

### 5.4 Halaman setelah membayar

- `GET /mobile/return/{code}`, di luar prefix API: halaman HTML tujuan `callback_url` Doku untuk booking aplikasi, di host
  mana pun, tanpa sesi dan tanpa `X-Api-Key`. Tidak membaca data; tombolnya membuka `dominic://bookings/{code}` (config
  `mobile.app_booking_url`, M-09). Bahasanya dari `Accept-Language` browser.
- Lokal dan tes (`PAYMENT_GATEWAY=fake`): `payment_url` menuju halaman bayar tiruan bertanda tangan
  `/mobile/fake-payment/{invoice}`, yang menandai tagihan lunas atau gagal lalu kembali ke `/mobile/return/{code}`. Di
  produksi dijawab 404.
- Alamat keduanya diawali `MOBILE_SITE_URL`, jadi harus bisa dijangkau HP.

### 5.5 Riwayat, detail, dan invoice

- `GET /me/bookings?page&per_page`: Booking[], terbaru lebih dulu; semua booking member dari situs, aplikasi, dan impor.
  `per_page` 1–50, bawaan 20. `meta`: `page`, `per_page`, `total`.
- `GET /me/bookings/{code}`: BookingDetail.
- `GET /me/bookings/{code}/invoice`: invoice PDF yang sama dengan situs (`application/pdf`, unduhan `invoice-{code}.pdf`),
  untuk booking `paid` dan `completed`; selain itu 404.
- Browser tidak membawa token aplikasi, jadi untuk membuka invoice di browser aplikasi memakai `invoice_url` BookingDetail:
  `GET /mobile/invoice/{code}` di luar prefix API, bertanda tangan dan berlaku 30 menit, seperti tautan invoice di email
  situs. Aplikasi mengambil detail booking lagi bila alamatnya sudah lewat 30 menit.
- Booking member lain dan kode yang tidak ada: 404 `NOT_FOUND`.

### 5.6 Status bayar dan batas permintaan

`GET /me/bookings/{code}/payment-status` → 200 PaymentStatus. Server membaca database. Selama booking menunggu, tagihan Doku
yang berumur paling sedikit 60 detik (anjuran Doku) ditanyakan ke Doku, paling sering sekali per 15 detik per tagihan, dan
pelunasannya lewat jalur yang sama dengan notifikasi Doku. Bila Doku tidak bisa dihubungi, status tidak berubah.

| Pembatas | Endpoint | Batas |
| --- | --- | --- |
| `mobile-booking` | `POST /bookings` | 10 per jam per member |
| `mobile-payment-status` | `GET /me/bookings/{code}/payment-status` | 20 per menit per member |

Semua tetap juga terkena `mobile-read` (§1.5).

### 5.7 Kode galat pemesanan

| HTTP | `code` | Kapan |
| --- | --- | --- |
| 403 | `EMAIL_NOT_VERIFIED` | Email member belum terverifikasi |
| 409 | `ROOM_UNAVAILABLE` | `error.availability_status`: `rate_not_set`, `sold_out`, atau `too_small` |
| 409 | `EXTRABED_UNAVAILABLE` | Sisa extrabed kurang, atau ada malam tanpa tarif extrabed |
| 422 | `EXTRABED_NOT_ALLOWED` | Extrabed untuk kamar yang tidak mengizinkannya |
| 422 | `PROMO_CODE_REJECTED` | `error.promo_problem` (§5.2) dan `error.quote` |
| 409 | `PRICE_CHANGED` | `error.quote` berisi rincian baru |
| 422 | `IDEMPOTENCY_KEY_REUSED` | Kunci yang sama untuk isi berbeda |
| 409 | `REQUEST_IN_PROGRESS` | Permintaan pertama dengan kunci yang sama belum selesai |
| 502 | `PAYMENT_PROVIDER_UNAVAILABLE` | Halaman bayar gagal dibuat; booking sudah ditandai gagal |
| 503 | `PAYMENT_NOT_CONFIGURED` | Pembayaran online hotel belum diatur |

---

## 6. Endpoint Inkremen 4: ulasan

Member menulis ulasan dari detail booking (keputusan M-12). Aturannya aturan formulir ulasan situs (`ReviewController`
situs, tautan dari email undangan dan halaman booking): hanya booking lunas yang tanggal check-out-nya sudah lewat
(`Booking::isReviewable()`), satu ulasan per booking (indeks unik `reviews.booking_id`), penilaian 1–5, komentar opsional,
dan ulasan baru berstatus `pending` sampai staf hotel menampilkannya di panel admin. Ulasan dari aplikasi masuk ke tabel
`reviews` yang sama, jadi moderasi, balasan hotel, beranda situs, dan `GET /hotels/{id}/reviews` tidak membedakan asalnya.
Endpoint di bagian ini ber-token (§4.1) dan menjawab `Cache-Control: no-store, private`. Implementasi:
`app/Http/Api/Mobile/Controllers/ReviewController.php`.

Alur di aplikasi:
1. Detail booking (`GET /me/bookings/{code}`) dengan `reviewable` true menampilkan tombol tulis ulasan.
2. Formulir mengirim `POST /me/bookings/{code}/review`; jawabannya MyReview berstatus `pending`.
3. Selama `review` tidak null, detail booking menampilkan ulasan itu, statusnya, dan balasan hotel bila ada.

### 6.1 Objek

**MyReview** (`POST /me/bookings/{code}/review`; `review` di BookingDetail): Review (§3.7) ditambah

| Field | Tipe | Aturan |
| --- | --- | --- |
| `status` | string | `pending` (menunggu moderasi staf), `published` (tampil di situs dan aplikasi), atau `hidden` (disembunyikan staf) |
| `created_at` | waktu | Waktu ulasan dikirim |

Field Review tetap sama: `id`, `reviewer_name` (nama yang tampil, `Member::publicName()`), `rating`, `comment`,
`stay_month`, `reply` (balasan hotel), dan `replied_at`. Balasan hotel bisa ada pada status apa pun.

**BookingDetail** mendapat dua field (§5.1):

| Field | Tipe | Aturan |
| --- | --- | --- |
| `reviewable` | bool | `true` bila booking lunas, tanggal check-out sudah lewat (status `completed`), dan belum punya ulasan; sama dengan syarat tautan "Tulis ulasan" di halaman booking situs |
| `review` | MyReview\|null | Ulasan member untuk booking ini, dari aplikasi maupun dari situs, apa pun statusnya |

### 6.2 `POST /me/bookings/{code}/review`

| Isian | Aturan |
| --- | --- |
| `rating` | Wajib, bilangan bulat 1–5 |
| `comment` | Opsional, teks paling panjang `booking.max_review_comment` (2.000 huruf; `GET /config`). Spasi di awal dan akhir dibuang; teks kosong disimpan sebagai tanpa komentar (`null`) |

Jawaban 201 MyReview dengan `status` `pending`.

- Isian diperiksa lebih dulu (422 `VALIDATION_FAILED`), lalu bookingnya.
- Booking member lain dan kode yang tidak ada: 404 `NOT_FOUND`.
- Booking yang sudah punya ulasan, dari aplikasi maupun situs: 409 `REVIEW_ALREADY_SUBMITTED`; ulasan pertama tidak
  berubah. Kiriman bersamaan untuk booking yang sama (tombol ditekan dua kali) dijawab sama oleh indeks unik.
- Booking yang belum bisa diulas: 409 `REVIEW_NOT_ALLOWED`. Ini booking yang belum lunas (menunggu, kedaluwarsa, gagal,
  dibatalkan) dan booking lunas yang tanggal check-out-nya hari ini atau nanti.
- Tidak ada `Idempotency-Key`: satu ulasan per booking sudah dijaga indeks unik. Batas permintaan hanya `mobile-read`
  (§1.5); situs membatasi formulir ulasannya karena bisa dibuka tanpa masuk, sedangkan endpoint ini butuh token.

### 6.3 Moderasi dan tampilan

| Langkah | Tempat | Hasil di API |
| --- | --- | --- |
| Tamu mengirim ulasan | Aplikasi atau formulir situs | `review.status` `pending`; belum ada di `GET /hotels/{id}/reviews` dan beranda situs |
| Staf menampilkan | Panel admin, Ulasan | `published`; tampil di `GET /hotels/{id}/reviews` (terbaru lebih dulu) dan beranda situs, dan dihitung di `rating` hotel |
| Staf menyembunyikan | Panel admin, Ulasan | `hidden`; hilang dari daftar ulasan dan rating, tetap terlihat oleh pemiliknya di detail booking |
| Staf membalas | Panel admin, Ulasan | `reply` dan `replied_at`, di detail booking pemiliknya dan, bila tampil, di daftar ulasan hotel |

Aplikasi tidak bisa mengubah atau menghapus ulasan, sama dengan situs.

### 6.4 Kode galat ulasan

| HTTP | `code` | Kapan |
| --- | --- | --- |
| 409 | `REVIEW_NOT_ALLOWED` | Booking belum lunas, atau tanggal check-out-nya belum lewat |
| 409 | `REVIEW_ALREADY_SUBMITTED` | Booking ini sudah punya ulasan; aplikasi memuat ulang detail booking untuk menampilkannya |

---

## 7. Endpoint Inkremen 5: hapus akun

Member menghapus akunnya sendiri (keputusan M-11), dari Profil aplikasi atau dari halaman web tanpa aplikasi. Kebijakan
Google Play mewajibkan keduanya untuk aplikasi yang bisa membuat akun: menu di dalam aplikasi, dan alamat web yang
didaftarkan di Play Console. Akun member dipakai bersama aplikasi dan situs (§4), jadi menghapusnya juga mengakhiri akses
di situs. Penghapusannya dikerjakan `App\Domain\Member\MemberDeletion`, yang dipakai API (`AccountDeletionController`)
maupun halaman web (`AccountDeletionPageController`). Endpoint API di bagian ini ber-token (§4.1) dan menjawab
`Cache-Control: no-store, private`.

Alur di aplikasi:
1. Profil, Hapus Akun, membuka dialog yang menjelaskan data yang dihapus dan yang tetap disimpan.
2. Akun dengan password (`has_password` true) mengisi password. Akun tanpa password (hanya Google) meminta kode lewat
   `POST /me/deletion-code`, lalu mengisi kode dari email.
3. Member mencentang persetujuan, lalu aplikasi mengirim `DELETE /me` sebagai `POST` dengan `X-HTTP-Method-Override`
   (§1.1).
4. Jawaban 200: aplikasi mengakhiri sesi tanpa `POST /auth/logout`, karena server sudah mencabut semua token, keluar dari
   Google Sign-In, lalu kembali ke Login dengan pesan. Jawaban 409 `ACCOUNT_HAS_ACTIVE_BOOKINGS`: dialog tetap terbuka
   dan menampilkan kode booking yang menahan.

### 7.1 Aturan

**Data yang dihapus dan yang disimpan.** Atas keputusan hotel, profil dianonimkan, bukan dihapus dari tabel: booking
dan ulasan merujuk member dengan kunci asing, dan riwayat transaksi tetap dibutuhkan hotel.

| Data | Setelah akun dihapus |
| --- | --- |
| Baris `members` | Dihapus lunak (`deleted_at`). `email`, `password`, `legacy_password`, `first_name`, `last_name`, `phone`, `country_id`, `avatar_url`, `email_verified_at`, dan `remember_token` dikosongkan; `accepts_marketing` menjadi `false` |
| Token aplikasi semua perangkat | Dihapus; permintaan berikutnya dengan token itu dijawab 401 `UNAUTHENTICATED` |
| Tautan Google (`member_social_accounts`) | Dihapus |
| Kode email (`member_auth_codes`) dan tautan atur password situs (`member_password_reset_tokens`) | Dihapus |
| Jawaban `Idempotency-Key` yang disimpan (`api_idempotency_keys`) | Dihapus |
| Booking, pembayaran, dan invoice | Disimpan utuh sebagai catatan transaksi, termasuk salinan nama, email, dan telepon tamu di booking. Panel admin tetap menampilkannya, dengan keterangan "(akun sudah dihapus)" di detail booking |
| Ulasan | Tetap tampil di situs dan di `GET /hotels/{id}/reviews`, dengan nama "Tamu" (`Member::publicName()`) |

Sesudahnya:
- Login dengan email lama, di aplikasi maupun di situs, gagal seperti email yang tidak terdaftar (401
  `INVALID_CREDENTIALS` di API). Akun tidak bisa dipulihkan.
- Email itu bebas dipakai lagi. Mendaftar (§4.4.3) atau masuk lewat Google (§4.4.2) membuat member baru tanpa riwayat
  akun lama. `ACCOUNT_UNAVAILABLE` tidak muncul, karena email dan tautan Google akun lama sudah dihapus.
- Alamat email lama menerima pemberitahuan "Akun Anda sudah dihapus" dalam bahasa permintaan (`MemberAccountDeleted`,
  lewat antrean), supaya pemiliknya tahu bila bukan dia yang menghapus.

**Syarat: tidak ada booking aktif.** Akun belum bisa dihapus selama member punya booking aktif, karena tamu masih
membutuhkan email konfirmasi, invoice, dan kabar dari hotel. Booking aktif adalah:
- `pending` yang batas bayarnya (`expires_at`) belum lewat (status `awaiting_payment`, §5.1);
- `paid` yang tanggal check-out-nya hari ini atau nanti (status `paid`).

Booking kedaluwarsa, gagal, dibatalkan, dan lunas yang tanggal check-out-nya sudah lewat (`completed`) tidak menahan.
Selama ada booking aktif, `POST /me/deletion-code` dan `DELETE /me` dijawab 409 `ACCOUNT_HAS_ACTIVE_BOOKINGS` dengan
`booking_codes`, yaitu kode booking itu urut tanggal check-in. Saat menghapus, syarat ini diperiksa lagi di dalam
transaksi yang mengunci baris member.

### 7.2 `DELETE /me`

| Isian | Aturan |
| --- | --- |
| `password` | Wajib bila `has_password` true dan `code` tidak dikirim. Password MD5 sistem lama juga diterima. Salah: 422 `fields.password` |
| `code` | Wajib bila `has_password` false: 6 angka dari `POST /me/deletion-code`. Boleh juga dipakai akun berpassword, karena pemilik email selalu bisa mengatur password lewat lupa password. Bila `code` dikirim, `password` tidak diperiksa |

Jawaban 200, `data: null`. Urutan pemeriksaan:
1. Isian: 422 `VALIDATION_FAILED`. Spasi di awal dan akhir kode dibuang, dan kode kosong dibaca sebagai tidak diisi.
2. Booking aktif: 409 (§7.1). Password dan percobaan kode belum terpakai.
3. Password (422 `fields.password`) atau kode (422 `CODE_INVALID`, lalu `CODE_EXPIRED`, §4.4.4).
4. Akun dihapus (§7.1).

Pembatas `mobile-auth` (§4.5): 5 percobaan per menit per member dan IP.

### 7.3 `POST /me/deletion-code`

Mengirim kode 6 angka ke email member, untuk akun tanpa password. Tanpa isian. Jawaban 202 PendingCode.

- Kode ini bertujuan hapus akun, dengan aturan §4.4.4: berlaku 30 menit, 5 percobaan, dan jeda 60 detik antar kode. Kode
  tujuan lain, misalnya verifikasi email, tidak berlaku.
- Booking aktif diperiksa lebih dulu: 409, dan tidak ada kode yang dikirim.
- Member tanpa email: 422 `fields.email`.
- Pembatas `mobile-code` (§4.5). Kode baru sebelum jeda habis: 429 `RATE_LIMITED` dengan `Retry-After`.

### 7.4 Kode galat hapus akun

| HTTP | `code` | Kapan |
| --- | --- | --- |
| 409 | `ACCOUNT_HAS_ACTIVE_BOOKINGS` | Masih ada booking aktif (§7.1). `error.booking_codes` (string[]) berisi kode booking itu, urut tanggal check-in |

Galat lain memakai kode yang sudah ada: 422 `VALIDATION_FAILED` (`fields.password`, `fields.code`, `fields.email`),
`CODE_INVALID`, `CODE_EXPIRED`, dan 429 `RATE_LIMITED`.

### 7.5 Halaman web hapus akun

`/mobile/delete-account`, di luar prefix API, adalah alamat yang didaftarkan di Play Console, untuk orang yang sudah
menghapus aplikasinya. Seperti halaman setelah membayar (§5.4), halaman ini bisa dibuka di host mana pun, tanpa sesi,
cookie, dan `X-Api-Key`; bahasanya dari `Accept-Language` browser. Jawabannya membawa `Cache-Control: no-store` dan
`noindex`, dan halaman ini 404 bila `MOBILE_API_ENABLED` mati.

| Langkah | Permintaan | Jawaban |
| --- | --- | --- |
| 1. Email | `GET /mobile/delete-account` | Penjelasan data yang dihapus dan disimpan, syarat booking aktif, tautan ke bagian masa simpan data di kebijakan privasi, dan isian email |
| 2. Kode | `POST /mobile/delete-account` dengan `email` | Halaman isian kode, sama untuk email apa pun. Kode hanya dikirim ke email member yang tidak dihapus. Selama jeda 60 detik tidak ada kode baru, dan halaman menampilkan sisa jedanya |
| 3. Hapus | `POST /mobile/delete-account/confirm` dengan `email`, `code`, `confirm` | Kode benar dan persetujuan dicentang: akun dihapus seperti `DELETE /me`, lalu halaman "Akun sudah dihapus". Masih ada booking aktif: 409, halaman yang mendaftar kode bookingnya |

- Galat isian dan kode dijawab 422 di halaman yang sama, dengan pesan API (§4.4.4). Kode untuk email yang tidak menerima
  kode dijawab seperti kode yang salah, dan booking aktif baru diperiksa setelah kode terbukti. Jadi halaman ini tidak
  bisa dipakai menebak email member atau bookingnya.
- Kode email menggantikan token CSRF: permintaan dari situs lain tidak bisa menghapus akun tanpa kode itu.
- Pembatas: langkah 2 memakai `mobile-code`, langkah 3 `mobile-auth` (§4.5).

---

## 8. Perbedaan dengan kontrak lama v0.4

| Kontrak lama | Kontrak ini |
| --- | --- |
| `HTTP_ERROR` untuk galat 4xx lain | `BAD_REQUEST`, dengan status asli |
| — | `ACCESS_KEY_INVALID` (403) untuk staging |
| Route fallback modul untuk alamat tak dikenal | Renderer galat untuk semua alamat di bawah `/api/mobile` |
| Batas `mobile-read` 60 per menit per IP | 120 per menit per IP |
| — | `GET /config` |
| `MOBILE_HOTEL_IDS` (id hotel) | `MOBILE_HOTELS` (kode hotel); kosong berarti semua hotel aktif |
| Gambar berupa URL tunggal (`*_url`, `images: string[]`, galeri `url`/`original_url`) | `Image` `{thumb, large}` (§3.1) |
| Hotel `alias`, `contact.website_url` dan `instagram_url` dari kolom lama | `code`; `website_url` dari domain utama; `social_links`; `whatsapp_url`; `offers_pickup` |
| Kamar `category`, `bed`, `breakfast`, `smoking`, `wifi`, `extrabed_allowed`, `price_from`, `image_url` | Tanpa `category`; `bed_type`, `includes_breakfast`, `is_smoking`, `has_wifi`, `allows_extrabed`, `nightly_price`, `image`; `type` selalu ada |
| Ketersediaan `units_available`, `total_price`, `avg_price_per_night`, `base_price_per_night`, `fits_guests`, `is_limited`; 14 malam, 30 tamu | `units_left`, `subtotal`, `average_nightly_price`, `normal_subtotal`, `minimum_rooms`; status `too_small` menggantikan `fits_guests`; batas dari `config/booking.php`; `sort` |
| Extrabed `?check_in`, harga tanggal check-in ditagih sekali, `max_qty` | `?check_in&check_out`, harga per malam, `price_per_unit`, `max_quantity` |
| Ulasan `date`, `room` | `stay_month`, `reply`, `replied_at`; hanya ulasan `published` |
| Acara: yang belum berakhir, urut tanggal mulai naik, filter `from`/`to` | Semua acara seperti situs, tanggal mulai terbaru lebih dulu; tanpa filter tanggal |
| — | `GET /promos`, `GET /promos/{id}` |
| Daftar dengan `meta.total` | `meta` kosong (kecuali ketersediaan dan ulasan) |
| Token modul sendiri, `device_name` | Token Sanctum; nama token = `device_id`; `device_name` tidak dipakai |
| Member `points`, `profile_complete`; `GET /me/points` | Dihapus (M-01); `email_verified`, `country`, `accepts_marketing`, `google_linked`; `GET /me/loyalty` |
| Daftar dengan `name`, `email`, `password` | Isian form daftar situs: `first_name`, `last_name`, `phone`, `country_id`, `password_confirmation`, `privacy`, `accepts_marketing` |
| Member dibuat setelah OTP benar; email terdaftar ditolak (422 `fields.email`) | Member dibuat saat mendaftar seperti di situs; jawaban selalu 202 (M-05) |
| `POST /auth/otp/resend` | `POST /auth/register/resend` |
| OTP daftar 10 menit, kode reset 30 menit | Semua kode 30 menit |
| Daftar, reset, dan ganti password menulis MD5 (K-01) | Password di-hash seperti situs; MD5 lama tetap diterima saat login lalu di-hash ulang |
| `forgot-password` 202 `data: null` | 202 PendingCode; jeda 60 detik berlaku untuk semua email |
| `PASSWORD_NOT_SET` | Tidak ada: akun tanpa password membuat password pertama lewat `PUT /me/password` |
| `PUT /me/password` → `data: null` | 200 Member |
| Telepon 11–19 angka | Pola dan panjang form profil situs (7–20 karakter); minimal 11 digit hanya untuk booking |
| 502 bila email kode gagal dikirim | Email lewat antrean, jadi tidak ada galat kirim email |
| — | `GET /countries`, `POST /me/email/verification`, `POST /me/email/verify` |
| — | `GOOGLE_EMAIL_UNVERIFIED`, `ACCOUNT_UNAVAILABLE`, `EMAIL_ALREADY_VERIFIED` |
| `POST /bookings/quote` 201 dengan `quote_id` yang berlaku 10 menit; `member_voucher_id` | 200 tanpa penyimpanan; `promo_code`; hasil kode promo, tamu berulang, dan potongan terpilih; kamar yang tidak bisa dipesan dijawab lewat `problem`, bukan 409 |
| `POST /bookings` dengan `quote_id`, `payment_method`, `pickup`, `note`; `PROFILE_INCOMPLETE` | Isian quote ditambah `expected_amount`, `guest_name`, `phone`, `pickup_point`, `special_request`; `EMAIL_NOT_VERIFIED` |
| `QUOTE_EXPIRED`, `VOUCHER_NOT_APPLICABLE` | Tidak ada; `PROMO_CODE_REJECTED`, `EXTRABED_NOT_ALLOWED`, `PAYMENT_NOT_CONFIGURED` |
| `GET /payment-methods`; metode bayar dipilih di aplikasi | Dihapus; metode dipilih di halaman Doku (M-04) |
| Price `rooms_subtotal`, `extrabed`, `discount` | `room_subtotal`, `extrabed_total` (BookingDetail) atau `extrabed.total` (Quote), `discount_total` |
| Status `checked_in` dan `under_review`; `source` `app` atau `website` | `completed` dan `cancelled`; `payment_received_after_close`; `source` `mobile` atau `web` |
| `GET /mobile/return?code=`, tombol hanya bila `MOBILE_APP_RETURN_URL` diisi | `GET /mobile/return/{code}` dengan tombol `dominic://bookings/{code}` |
| `payment-status` 12 per menit; Doku ditanyakan per 15 detik hanya untuk booking aplikasi, dan modul menyelesaikan booking sendiri | 20 per menit; tagihan Doku berumur 60 detik ditanyakan paling sering per 15 detik, lewat jalur notifikasi Doku situs |
| — | `GET /me/bookings/{code}/invoice` |
| `GET /vouchers`, klaim, `GET /me/vouchers` | Dihapus (M-01) |
| Ulasan hanya dibaca | `POST /me/bookings/{code}/review` (M-12); `reviewable` dan `review` di BookingDetail; `REVIEW_NOT_ALLOWED`, `REVIEW_ALREADY_SUBMITTED` |
| — | Hapus akun (M-11): `POST /me/deletion-code`, `DELETE /me`, halaman `/mobile/delete-account`; `ACCOUNT_HAS_ACTIVE_BOOKINGS` |
