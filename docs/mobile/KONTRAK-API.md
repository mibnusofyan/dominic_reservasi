# Kontrak API Mobile — Dominic Groups

> **Status:** v1.0-draf, berlaku untuk `/api/mobile/v1` di project ini (Laravel 13); endpoint Inkremen 0 sudah ada
> **Tanggal:** 30 November 2026
> **Acuan:** `docs/mobile/RENCANA-PENGEMBANGAN.md` (§4.1, §5)
>
> Kontrak ini merinci setiap field: tipe, sumber, dan aturannya. Bila berbeda dengan rencana, kontrak ini yang berlaku dan
> rencana ikut diperbarui. Konvensinya meneruskan kontrak API lama (`Dominic web app/docs/mobile-api/KONTRAK-API.md` v0.4
> §1), sehingga lapisan `ApiClient` aplikasi Flutter tetap terpakai.
>
> **Riwayat revisi**
> - v1.0-draf (30 November 2026): konvensi umum (§1) dan endpoint Inkremen 0 (§2).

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
  `error-api-disabled`, `error-access-key-invalid`.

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

## 3. Perbedaan dengan kontrak lama v0.4 di bagian ini

| Kontrak lama | Kontrak ini |
| --- | --- |
| `HTTP_ERROR` untuk galat 4xx lain | `BAD_REQUEST`, dengan status asli |
| — | `ACCESS_KEY_INVALID` (403) untuk staging |
| Route fallback modul untuk alamat tak dikenal | Renderer galat untuk semua alamat di bawah `/api/mobile` |
| Batas `mobile-read` 60 per menit per IP | 120 per menit per IP |
| — | `GET /config` |
