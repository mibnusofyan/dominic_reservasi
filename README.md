# Dominic Groups — Website Reservasi

Project baru pengganti website reservasi lama. Rencana, rancangan skema, dan matriks fitur ada di
repositori lama, folder `docs/rewrite/`.

## Kebutuhan

- PHP 8.5 (sementara 8.4 masih diterima sampai PHP 8.5 terpasang di semua komputer pengembang)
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
