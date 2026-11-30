# Kontrak API Mobile — Dominic Groups

> **Status:** v1.1-draf, berlaku untuk `/api/mobile/v1` di project ini (Laravel 13); endpoint Inkremen 0 dan 1 sudah ada
> **Tanggal:** 30 November 2026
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

---

## 1. Konvensi umum

### 1.1 Alamat dan bentuk jawaban

- **Alamat dasar:** `https://<host situs>/api/mobile/v1`. Lokal: `http://127.0.0.1:8010/api/mobile/v1`. API tidak bergantung
  pada nama host (hotel dipilih lewat parameter), jadi bisa dilayani di host situs grup.
- **Header permintaan:** `Accept: application/json`; `Accept-Language: id` atau `en` (§1.3); `Content-Type: application/json`
  untuk permintaan yang membawa isi; `Authorization: Bearer <token>` untuk endpoint ber-token (Inkremen 2); `X-Api-Key` di
  staging (§1.5).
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
  kedaluwarsa ditolak. Penerbitan dan masa berlaku token dirinci di Inkremen 2.
- **Batas:** 120 permintaan per menit per IP untuk semua endpoint (`mobile-read`). Endpoint akun dan booking mendapat batas
  sendiri di inkremennya.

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
  `error-validation-availability`.
- Data katalog contoh ditulis `tests/Support/MobileCatalog.php` dengan id tetap; request contoh memakai alamat
  `http://localhost`, supaya alamat situs hotel di contoh tidak bergantung pada `APP_URL`.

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

## 4. Perbedaan dengan kontrak lama v0.4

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
