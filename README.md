# Dominic Groups — Website Reservasi

Project baru pengganti website reservasi lama. Rencana, rancangan skema, dan matriks fitur ada di
repositori lama, folder `docs/rewrite/`. Rencana dan kontrak API aplikasi mobile ada di
`docs/mobile/`.

## Kebutuhan

- PHP 8.5
- Composer 2, Node 24
- Docker, untuk MariaDB 11.8 (versi yang sama dengan produksi)

## Menyiapkan lingkungan lokal

```bash
docker compose up -d
composer setup
```

Database berjalan di `127.0.0.1:3311`. Container membuat dua database: `dominic_reservasi` untuk
pengembangan dan `dominic_reservasi_test` untuk tes.

## Perintah sehari-hari

| Perintah | Kegunaan |
| --- | --- |
| `composer dev` | Menjalankan server, antrean, log, dan Vite sekaligus |
| `composer format` | Merapikan gaya kode dengan Pint |
| `composer lint` | Memeriksa gaya kode tanpa mengubah berkas |
| `composer analyse` | Analisis statis dengan Larastan |
| `composer test` | Menjalankan tes dengan Pest di MariaDB |
| `composer check` | Ketiganya sekaligus; ini yang dijalankan CI |

## Gambar

Ukuran turunan gambar (WebP kecil dan besar) dibuat lewat antrean. Pekerja antrean memerlukan batas
memori yang lebih besar dari bawaan PHP untuk gambar beresolusi tinggi:

```bash
php -d memory_limit=1G artisan queue:work --memory=1024
```

Untuk membuat ulang ukuran turunan semua gambar, misalnya setelah impor gambar lama:

```bash
php artisan media-library:regenerate
```

## Pembayaran

Lokal dan tes memakai pembayaran tiruan (`PAYMENT_GATEWAY=fake`). Untuk mencoba Doku sandbox, isi `PAYMENT_GATEWAY=doku`
dan `DOKU_*` dari Back Office sandbox Doku di `.env`; di luar produksi, alamat API produksi Doku ditolak. Notifikasi
Doku tidak bisa menjangkau lokal, jadi setelah membayar di simulator sandbox
(`https://sandbox.doku.com/integration/simulator/`), lunasi booking lewat cek status, paling cepat semenit setelah
booking dibuat:

```bash
php artisan payments:reconcile
```

Di server, penjadwal (`schedule:run` setiap menit) menjalankan `bookings:expire` setiap menit dan
`payments:reconcile` setiap lima menit. Notification URL di Back Office Doku: `/payments/doku/notification`. Alamat itu,
dan alamat lama `/api/cek-payment-auto`, tetap menerima notifikasi selama mode pemeliharaan (`php artisan down`),
sedangkan penjadwal berhenti sampai `php artisan up`.

## Uji beban

`scripts/load-test.mjs` mengukur halaman pencarian dan kamar (`browse`) serta checkout bersamaan (`checkout`), tanpa
dependensi tambahan. Satu proses `php artisan serve` hanya melayani satu permintaan sekaligus, jadi jalankan beberapa
proses di port berbeda dan berikan semuanya ke `--bases`:

```bash
node scripts/load-test.mjs browse --bases=http://127.0.0.1:8101,http://127.0.0.1:8102 --hotel-host=dominic.localhost --check-in=2027-02-01 --nights=2
```

Skenario `checkout` membuat booking sungguhan untuk member uji. Pilihan lengkap dan peringatannya ada di kepala berkas.

## Deploy

Server tidak punya Node, jadi aset tidak dibangun di sana. Aset setiap commit `main` yang lolos CI diterbitkan job
`publish-build` ke branch `build-assets` (`scripts/publish-build.sh`), satu commit untuk setiap commit `main`. Branch itu
hanya berisi isi `public/build` dan tidak di-merge ke mana pun.

Di server, dari folder project:

```bash
PHP=/usr/local/lsws/lsphp85/bin/php bash scripts/deploy.sh
```

Skrip itu mengambil `main` dan aset yang dibangun dari commit yang sama. Lalu skrip memasang kode, aset, dan dependensi
PHP, menjalankan migrasi, menyimpan cache, dan memulai ulang antrean. Sebelum mengubah apa pun, skrip berhenti bila:

- project tidak berada di branch `main`;
- ada perubahan pada berkas yang dilacak git;
- commit di server tidak ada di riwayat `main`;
- aset untuk commit `main` terbaru belum diterbitkan.

Keluaran setiap langkah dicatat di `storage/logs/deploy.log`. Migrasi berjalan tanpa mode pemeliharaan. Langkah server
staging ada di `docs/rewrite/RUNBOOK-STAGING.md` repositori lama, dan cutover produksi mengikuti `RUNBOOK-CUTOVER.md`.
