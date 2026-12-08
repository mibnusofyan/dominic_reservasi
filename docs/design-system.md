# Design system Dominic Hotel Groups

Dokumen ini menjelaskan tampilan situs reservasi Dominic setelah redesign: token, komponen, dan aturan pemakaiannya.
Bahasa visualnya mengikuti Airbnb, tetapi identitasnya tetap Dominic: **warna utama biru Dominic**, bukan merah
Rausch milik Airbnb.

Redesign ini hanya mengubah tampilan. Fitur, alur, alamat, isian formulir, dan teks yang diuji test tidak berubah.
Yang ditiru dari Airbnb adalah design system-nya (warna netral, tipografi, bentuk, jarak, gerak), bukan fiturnya.

Sumber kebenaran ada di kode:

| Bagian | Berkas |
| --- | --- |
| Token dan kelas komponen | `resources/css/app.css` |
| Font (diunduh saat build, disajikan sendiri) | `vite.config.js` |
| Komponen Blade situs | `resources/views/components/site/*` |
| Komponen dan tata letak admin | `resources/views/components/admin/*`, `resources/views/components/layouts/admin*.blade.php` |
| Halaman statis tanpa Vite | `public/css/errors.css`, `public/css/mobile.css` |
| Navigasi halaman (paginasi) | `resources/views/vendor/pagination/tailwind.blade.php` |

## 1. Asal-usul: dari explore-solo ke Dominic

Design system ini disusun dari analisis proyek **explore-solo** (frontend React yang meniru Airbnb). Yang diambil
adalah keputusan desainnya, bukan kodenya: Dominic memakai Blade dan Tailwind CSS v4, bukan React, jadi setiap
komponen ditulis ulang sebagai kelas CSS dan komponen Blade.

| explore-solo (React) | Dominic (Blade + Tailwind v4) | Catatan |
| --- | --- | --- |
| `--color-brand-500: #ff385c` (Rausch) | `--color-brand-500: #0a5cfe` | Biru identitas Dominic dari situs lama. |
| Gradasi Rausch di tombol utama | `.btn-brand`: gradasi `#1766ff → #0a5cfe → #0846d4` | Hanya untuk ajakan utama. |
| `--color-ink: #222222` | `--color-ink: #222222` | Sama. |
| `--color-muted: #6a6a6a` | `--color-muted: #6a6a6a` | Sama. |
| `--color-line: #dddddd` | `--color-line: #dddddd` | Ditambah `line-soft` (#ebebeb) untuk garis pemisah bagian. |
| `--color-soft: #f7f7f7` | `--color-soft: #f7f7f7` | Ditambah `mist` (#f2f2f2) untuk latar sorot. |
| `--shadow-card`, `--shadow-pill`, `--shadow-float` | Sama persis | Ditambah `--shadow-badge`. |
| Plus Jakarta Sans | Plus Jakarta Sans | Pengganti Airbnb Cereal; di Dominic dimuat dari server sendiri. |
| Komponen React (kartu, bilah cari, modal masuk) | Kelas `.card*`, `.search-*`, komponen `x-site.*` | Ditulis ulang, tidak disalin. |

## 2. Prinsip

1. **Netral dulu, biru seperlunya.** Seperti Rausch di Airbnb, biru hanya untuk ajakan utama (cari, pesan, bayar,
   masuk) dan penanda aktif kecil. Selebihnya hitam, abu, dan putih.
2. **Foto sebagai pusat perhatian.** Sudut foto membulat besar (20px), teks di sekitarnya tenang.
3. **Bagian dipisah garis tipis**, bukan kotak berwarna: `border-t border-line-soft` di antara bagian halaman,
   seperti halaman listing Airbnb.
4. **Ringkasan harga melayang di kanan.** Di layar lebar, kartu ringkasan (`card-elevated`) menempel saat digulir
   (`lg:sticky lg:top-28`). Di ponsel kartu itu naik ke atas isi (`order-first`).
5. **Satu ajakan utama per layar.** Tombol lain memakai gaya hitam, garis, atau tautan bergaris bawah.
6. **Tanpa gaya atau skrip inline.** Content-Security-Policy melarangnya; semua gaya lewat kelas.

## 3. Token

### 3.1 Warna merek

| Token | Nilai | Pemakaian |
| --- | --- | --- |
| `brand-50` | `#eef4ff` | Latar penanda lembut, `::selection` memakai `brand-100`. |
| `brand-100` | `#dbe7ff` | |
| `brand-200` | `#bdd3ff` | Garis lencana biru. |
| `brand-300` | `#8fb4ff` | |
| `brand-400` | `#4f88ff` | |
| **`brand-500`** | **`#0a5cfe`** | Warna identitas. Inti gradasi `.btn-brand`. |
| `brand-600` | `#084bd0` | Teks biru di atas putih (nama hotel di kartu), sorot tombol. |
| `brand-700` | `#0a3da6` | Teks lencana biru. |
| `brand-800`–`950` | `#0c3283` – `#0b1a40` | Latar gelap bila diperlukan. |

Kuning lama Dominic tetap ada sebagai aksen kecil (`accent-300/400/500`), misalnya lencana diskon.

### 3.2 Netral (dinamai menurut peran)

| Token | Nilai | Peran |
| --- | --- | --- |
| `ink` | `#222222` | Teks utama, tombol hitam, cincin fokus. |
| `ink-soft` | `#484848` | Teks paragraf panjang. |
| `muted` | `#6a6a6a` | Teks kedua, keterangan. |
| `subtle` | `#929292` | Garis isian, teks yang sangat sekunder. |
| `line` | `#dddddd` | Garis kartu dan isian. |
| `line-soft` | `#ebebeb` | Garis pemisah bagian dan kepala halaman. |
| `mist` | `#f2f2f2` | Latar sorot (tombol ikon, menu aktif). |
| `soft` | `#f7f7f7` | Latar lembut (panel, latar panel admin). |

### 3.3 Status

| Token | Nilai | Latar lembut |
| --- | --- | --- |
| `success` | `#007a05` | `success-soft` `#ecf7ec` |
| `warning` | `#a85d00` | `warning-soft` `#fff6e5` |
| `danger` | `#c13515` | `danger-soft` `#fff0ed` |

Hijau sukses Airbnb aslinya `#008a05`; di sini sedikit digelapkan supaya teks kecil di atas `success-soft` tetap
kontras minimal 4,5:1 (WCAG AA).

### 3.4 Pemetaan palet bawaan Tailwind (khusus admin)

Puluhan halaman admin memakai palet `slate`, dan beberapa test mengunci nama kelasnya. Daripada menulis ulang setiap
halaman, palet itu dipetakan ke netral Airbnb di `@theme`:

| Kelas lama | Menjadi |
| --- | --- |
| `slate-50` / `100` / `200` / `300` | `#f7f7f7` / `#f2f2f2` / `#ebebeb` / `#dddddd` |
| `slate-400` / `500` / `600` | `#b0b0b0` / `#717171` / `#5e5e5e` |
| `slate-700` / `800` / `900` / `950` | `#484848` / `#333333` / `#222222` / `#161616` |
| `red-700` (pesan salah formulir admin) | `#c13515`, sama dengan `danger` |

Warna peringatan lain di admin (kuning, hijau, merah) sudah diganti token status di atas. Jangan memakai palet
bawaan Tailwind lain di kode baru; pakai token peran.

### 3.5 Tipografi

Font: **Plus Jakarta Sans** (bobot 400–800), diunduh saat build oleh `laravel-vite-plugin` dan disajikan dari server
sendiri lewat direktif `@fonts`. Font tidak di-preload: plugin versi 3.2.1 menulis WOFF2 dan WOFF sebagai dua
`@font-face` terpisah, dan browser memakai WOFF, jadi preload WOFF2 hanya menambah unduhan (lihat komentar di
`vite.config.js`).

| Peran | Kelas | Ukuran |
| --- | --- | --- |
| Judul besar | `text-display` | 48px, tebal 800, jarak huruf −0,03em. Judul slide hero beranda memakai ukuran setara (`text-[2rem] sm:text-5xl`, dikunci test). |
| Judul halaman (h1) | `.section-title` | 26px → 32px, tebal 700 |
| Judul bagian (h2) | `.section-heading` | 22px, tebal 600 |
| Label kecil berwarna | `.eyebrow` | 12px, huruf besar, biru |
| Paragraf pembuka | `.lead` | 16px → 18px, `muted` |
| Teks panjang dari Markdown | `.prose-site` | 16px, tinggi baris 1,7 |
| Label kotak pemesanan | `text-micro` | 10px, tebal 800 |

Judul tebal dengan jarak huruf rapat dan tanpa huruf besar semua, seperti Airbnb.

### 3.6 Bentuk, bayangan, dan gerak

| Token | Nilai | Pemakaian |
| --- | --- | --- |
| `radius-field` | 12px | Isian formulir, kotak pemesanan. |
| `radius-card` | 16px | Kartu, panel, pesan. |
| `radius-photo` | 20px | Foto kamar dan galeri. |
| `radius-hero` | 32px | Foto hero beranda. |
| Tombol | `rounded-full` | Semua tombol situs berbentuk pil. |
| `shadow-pill` | | Bilah cari, pemilih hotel admin. |
| `shadow-card` | | Kartu melayang, kartu admin saat disorot. |
| `shadow-float` | | Menu tarik-turun, bagian bilah cari yang aktif. |
| `shadow-badge` | | Lencana dan tombol putih di atas foto. |
| `ease-standard` | `cubic-bezier(0.2, 0, 0, 1)` | Kurva gerak standar. |
| `animate-pop`, `animate-fade` | 0,16 dtk / 0,3 dtk | Munculnya menu dan konten. |

Panel admin sengaja memakai sudut 8px (`rounded-lg`) supaya tetap padat sebagai alat kerja.

## 4. Tata letak

| Kelas | Lebar | Pemakaian |
| --- | --- | --- |
| `.container-page` | sampai 1760px, tepi 20 → 80px | Beranda, daftar kamar, galeri. |
| `.container-narrow` | sampai 1280px | Halaman rinci: kamar, checkout, booking, event. |
| `.container-text` | sampai 768px | Formulir pendek dan teks. |

Kepala situs lengket setinggi 5rem; `scroll-padding-top: 6rem` menjaga tautan jangkar tidak tertutup.

## 5. Komponen CSS (`app.css`)

### Tombol

| Kelas | Kapan dipakai |
| --- | --- |
| `.btn-brand` | Satu ajakan utama per layar: cari, pesan, bayar, masuk. Gradasi biru. |
| `.btn-dark` | Aksi kuat kedua: simpan profil, unduh invoice, tulis ulasan. |
| `.btn-outline` | Aksi pendamping: lihat rincian, pakai promo. |
| `.btn-light` | Tombol putih di atas foto. |
| `.btn-soft` | Aksi ringan di atas latar putih. |
| `.btn-sm`, `.btn-lg`, `.btn-block` | Ukuran dan lebar penuh. |
| `.btn-icon`, `.btn-icon-light` | Tombol ikon bulat (bahasa, panah karusel). |
| `.link` | Tautan teks tebal bergaris bawah, seperti "Tampilkan lebih banyak". |

### Isian formulir

- `.label`, `.field`, `.field-hint`, `.field-error`. Isian salah ditandai `aria-invalid="true"`, dan gayanya ikut
  dari atribut itu.
- `select.field` dan `.select-chevron` memakai ikon panah dari `resources/images/chevron-down.svg`. Gambar data URI
  tidak boleh karena CSP (`img-src 'self'`), jadi `vite.config.js` memakai `assetsInlineLimit: 0`.
- `.rating-scale`, `.rating-option`, `.rating-star`: bintang penilaian yang terisi sampai pilihan, hanya dengan CSS
  (`:has()`), dipakai di formulir ulasan.

### Bilah cari dan kotak pemesanan

- `.search-bar`, `.search-fields`, `.search-segment`, `.search-label`, `.search-input`: kotak bergaris di ponsel,
  pil di layar lebar, dengan label mengambang. Seluruh bagian bisa diklik.
- `.booking-fields`, `.booking-cell`, `.booking-label`, `.booking-input`: kotak tanggal bergaris di kartu harga
  kamar, seperti kartu pemesanan Airbnb.

### Permukaan

| Kelas | Pemakaian |
| --- | --- |
| `.card` | Kartu bergaris (riwayat booking, kartu kontak). |
| `.card-elevated` | Kartu melayang: ringkasan pesanan, harga, kartu masuk. |
| `.panel` | Kotak latar lembut tanpa garis. |
| `.menu-panel`, `.menu-item`, `.menu-divider` | Menu tarik-turun akun dan hotel. |

### Lencana dan pesan

- `.badge` dengan `.badge-neutral`, `.badge-brand`, `.badge-success`, `.badge-warning`, `.badge-danger`.
- `.badge-photo`: lencana putih buram di atas foto.
- `.alert` dengan `.alert-info`, `.alert-success`, `.alert-warning`, `.alert-danger`, biasanya dengan ikon di depan
  teksnya.

### Navigasi

- `.chip`: pil pilihan, yang terpilih ditandai `aria-current`.
- `.tab`: tab dengan garis bawah, seperti tab kategori Airbnb.
- Paginasi (`vendor/pagination/tailwind.blade.php`): angka dalam lingkaran, halaman aktif hitam, versi ringkas di
  ponsel, dan ringkasan "1–12 dari 13".
- `scrollbar-none` (utility): baris geser mendatar tanpa batang gulir.

### Panel admin

- `.admin-input` (dengan panah sendiri untuk `select`), `.admin-btn`, `.admin-btn-secondary`, `.admin-btn-danger`,
  `.admin-link`.

## 6. Komponen Blade

### Situs (`x-site.*`)

| Komponen | Isi |
| --- | --- |
| `icon` | Satu set ikon garis (stroke 1,75), termasuk ikon media sosial. Pakai `name` dan `stroke`. |
| `hotel-logo` | Logo hotel (ukuran `thumb`) di kotak putih bergaris 64×40px untuk daftar hotel di menu hotel dan menu akun versi ponsel, jadi nama hotel tetap sejajar walau logo persegi atau melebar. Hotel tanpa logo memakai ikon gedung. Logo dimuat saat menu dibuka (`loading="lazy"`). |
| `page-header` | Breadcrumb dan judul halaman (h1 `.section-title`). |
| `breadcrumbs` | Jejak halaman dengan data terstruktur JSON-LD. |
| `section` | Bagian halaman berjudul, latar putih atau lembut. |
| `search-form` | Bilah cari kamar (pil atau bertumpuk). |
| `search-results`, `room-result`, `stay-price` | Hasil pencarian dan kartu harga menginap. |
| `room-card` | Kartu kamar dengan foto 4:3 membulat. |
| `photo-grid` | Kisi foto galeri dengan lightbox. |
| `content-card` | Kartu fasilitas, paket, promo. |
| `event-date` | Tanggal event dengan ikon kalender. |
| `empty` | Keadaan kosong dengan ikon bulat dan teks. |
| `auth-card` | Kartu masuk dan daftar, seperti jendela masuk Airbnb: judul kecil di tengah kepala kartu. |
| `google-button` | Pembatas "atau" dan tombol masuk dengan Google. |
| `json-ld` | Data terstruktur untuk mesin pencari. |

### Admin (`x-admin.*` dan tata letak)

- **Tata letak admin**: menu samping terang dengan garis tipis, dikelompokkan (Reservasi, Kamar & harga, Konten
  situs, Pengaturan). Di atasnya tampil logo hotel yang sedang dikelola (ukuran `thumb`, tinggi 40px, lebar paling
  besar 88px), juga di kepala halaman versi ponsel. Hotel tanpa logo memakai huruf awal namanya di kotak biru bergradasi,
  dan staf yang belum punya hotel melihat huruf awal nama grup. Setiap menu punya ikon garis `x-site.icon` berukuran 18px: abu (`muted`), menghitam saat
  disorot, dan biru (`brand-600`) pada menu yang sedang dibuka. Modul yang juga ada di menu situs publik memakai ikon
  yang sama (Kamar `bed`, Fasilitas `sparkles`, Paket `gift`, Promo `tag`, Event `calendar`, Booking `receipt`).
  Kepala lengket berisi pemilih hotel berbentuk pil, inisial staf, dan tombol keluar. Di ponsel menu berubah menjadi
  baris cip yang bisa digeser, tanpa ikon.
- **Tata letak tamu admin**: kartu masuk seperti di situs, dengan tombol biru selebar kartu.
- `badge` (dengan titik penanda, nada `amber`, `green`, `red`, netral), `card`, `empty`, `flash` (dengan ikon),
  `table` (kepala abu huruf biasa, baris menyala saat disorot), `filters`, `filter-field`, `form-field`, `field`,
  `move-buttons`, `image-field`, `image-manager`.

## 7. Halaman statis tanpa Vite

Halaman galat (`errors/*`) dan halaman untuk aplikasi mobile (`mobile/*`) harus tampil walau hasil build tidak ada,
jadi gayanya di berkas statis `public/css/errors.css` dan `public/css/mobile.css`. Nilai di sana **disalin** dari
token di atas (biru, netral, tombol pil bergradasi). Bila token berubah, ubah juga kedua berkas itu.

Font Plus Jakarta Sans tidak dimuat di halaman ini; mereka memakai font sistem bila font itu tidak terpasang.

## 8. Aksesibilitas dan keamanan

- Cincin fokus hitam 2px untuk semua elemen (`:focus-visible`), jelas di atas putih maupun foto.
- Kontras teks minimal 4,5:1; warna status sudah diperiksa terhadap latar lembutnya.
- `prefers-reduced-motion` mematikan animasi dan transisi.
- Kotak centang dan radio memakai `accent-color: ink`.
- Tanpa `style=""`, `<style>`, atau skrip inline (CSP). Pengecualian satu-satunya: `<style nonce>` untuk
  `@font-face` dari direktif `@fonts`. Mengatur gaya lewat JavaScript (CSSOM) tetap boleh.
- Invoice PDF (`booking/invoice`) dirender dompdf dan boleh memakai gaya inline; tampilannya tidak ikut redesign.

## 9. Aturan untuk tampilan baru

1. Pakai token peran (`ink`, `muted`, `line`, `success`, …), jangan menulis kode warna langsung di Blade. Kode
   warna langsung hanya ada di berkas statis (bagian 7) dan gradasi tombol utama.
2. Satu `.btn-brand` per layar. Aksi lain memakai `.btn-dark`, `.btn-outline`, atau `.link`.
3. Pisahkan bagian dengan `border-t border-line-soft`, bukan latar berwarna.
4. Ikon dari `x-site.icon`. Tambahkan ikon baru di sana dengan gaya garis yang sama.
5. Beberapa kelas dan potongan markup dikunci test. Jangan ganti tanpa memperbarui test-nya:
   - `<h1 class="section-title mt-2">` pada `page-header`;
   - `class="mt-1 text-sm text-red-700"` pada pesan salah formulir admin;
   - `class="admin-input mt-1"` dan `class="mt-0.5"` pada beberapa isian admin;
   - label kartu dashboard `block text-sm text-slate-600`;
   - tombol naik/turun (`move-buttons`): satu karakter ▲/▼ dalam `<span aria-hidden="true">`;
   - tautan menu admin berisi teks saja (test membaca labelnya), jadi ikon menu samping berada di `<li>`, di luar
     tautan;
   - `<select id="active-hotel" name="hotel_id" data-submit-on-change`;
   - `public/css/errors.css` memuat `main { max-width: 28rem;`.
6. Kelas Tailwind di komponen kelas (`@layer components`) kalah oleh utility, jadi utility di Blade bisa menimpa
   komponen tanpa `!important`.
