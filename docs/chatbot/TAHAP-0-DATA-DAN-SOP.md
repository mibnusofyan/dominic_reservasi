# Lembar kerja Tahap 0 — Dominic Hotel Purwokerto

**Tujuan:** menyiapkan informasi hotel yang boleh disampaikan bot, alur penyerahan ke admin, dan set uji independen untuk hotel ID 1. Staf validator dan pemegang set uji sudah tersedia. Target yang disepakati adalah 48 skenario FAQ dan 12 skenario operasional.

## 1. FAQ tervalidasi untuk hotel ID 1

Menurut konfirmasi tim, staf Dominic Hotel telah memvalidasi **24 dari 24 topik**. Gunakan [FAQ operasional Indonesia dan Inggris](data/faq-operasional.csv) untuk jawaban bot dan kunci evaluasi. Versi ini memuat keputusan tim tentang late check-out (FAQ 02) serta tarif extra bed per malam (FAQ 05 dan 09). [CSV asli dari staf](data/faq.csv) disimpan sebagai arsip. ID 1–24 masing-masing muncul sekali dan seluruh baris memiliki `hotel_id = 1`.

Catat SHA-256 FAQ operasional `4f64d2c4e02f0fee3ad20d68b349f342762f995d1c8ad7c786c005dfdbb13b9f` saat membekukan set uji. Tanggal peninjauan staf tidak tercantum dalam CSV asli.

| ID FAQ | Kategori | Topik tervalidasi |
| --- | --- | --- |
| 01–07 | Kebijakan | Jam check-in/out, early check-in dan late check-out, pembatalan dan refund, deposit, tamu tambahan dan anak, hewan peliharaan, merokok. |
| 08–10 | Kamar | Perbedaan tipe kamar, extra bed, perlengkapan kamar. |
| 11–17 | Fasilitas | Sarapan, DM Coffee, kolam renang, parkir, Wi-Fi, laundry, ruang pertemuan dan acara. |
| 18–19 | Lokasi | Jarak dan waktu tempuh, layanan antar-jemput. |
| 20–22 | Pembayaran | Metode pembayaran daring, pembayaran di hotel, invoice. |
| 23–24 | Lainnya | Jam resepsionis dan WhatsApp staf, kontak darurat. |

### Penerapan pada jawaban bot dan kunci evaluasi

- **FAQ 02 — late check-out.** Untuk late check-out hingga pukul 15.00 WIB, tarifnya 50% dari harga kamar satu malam. Setelah 15.00 hingga dan termasuk 18.00 WIB, bot mengarahkan tamu ke resepsionis untuk konfirmasi biaya. Setelah pukul 18.00 WIB, tarifnya satu malam penuh. Persetujuan late check-out mengikuti ketersediaan. Untuk early check-in mulai 10.00 hingga sebelum jam check-in reguler, nominal juga perlu dikonfirmasi bila ditanyakan.
- **FAQ 05 dan 09 — extra bed.** Biaya dihitung per malam. Total = jumlah extra bed × jumlah tarif semua malam dari check-in hingga malam sebelum check-out. Sebelum memberi subtotal, cek apakah kamar mengizinkan extra bed, jumlahnya dalam batas lima per pemesanan, serta tarif dan stok hotel 1 tersedia untuk setiap malam. Jika data belum mencukupi, tawarkan pengecekan oleh admin. Tampilkan subtotal extra bed terpisah dari subtotal kamar. [Tarif dan stok per malam](../../app/Domain/Inventory/ExtrabedStock.php) · [Perhitungan total](../../app/Domain/Inventory/ExtrabedAvailability.php)
- **FAQ 22 — invoice website.** Saat menjelaskan kapan PDF dapat diakses, sertakan syarat pembayaran telah diterima. Laravel mengirim tautan melalui email konfirmasi pembayaran dan membatasi akses invoice pada booking berstatus lunas. [Notifikasi booking](../../app/Domain/Booking/BookingNotifier.php) · [Akses PDF](../../app/Http/Controllers/InvoiceController.php)
- **FAQ 23 — kontak staf.** Resepsionis tersedia 24 jam. WhatsApp staf beroperasi setiap hari pukul 08.00–22.00 WIB. Di luar jam tersebut, arahkan tamu ke telepon resepsionis pada jawaban staf. Nomor WhatsApp publik untuk handoff dicocokkan dengan data hotel dan kontak yang disetujui untuk demo.

## 2. Alur dari bot ke admin untuk prototipe

Untuk prototipe, gunakan **dua nomor dan dua chat**. Tamu berbicara dengan bot di nomor uji. Ketika ingin memesan atau berbicara dengan staf, tamu membuka WhatsApp admin dari tautan dan menekan **Kirim**. Admin menerima draf yang dikirim tamu. Bot hanya dapat mencatat bahwa tautan sudah ditawarkan. [Panduan click-to-chat WhatsApp](https://faq.whatsapp.com/5913398998672934)

| Langkah | Alur yang disepakati untuk demo | Bukti yang bisa diamati |
| --- | --- | --- |
| 1. Kenali permintaan | Tawarkan admin ketika tamu ingin memesan, meminta staf, atau membutuhkan keputusan hotel, misalnya biaya late check-out pukul 17.00 WIB. Untuk permintaan langsung, segera berikan pilihan tersebut meski tanggal menginap belum diketahui. | Penguji dapat meminta admin dari awal, setelah pencarian, atau saat FAQ membutuhkan konfirmasi staf. |
| 2. Siapkan ringkasan | Untuk reservasi, tampilkan **hotel, tanggal masuk–keluar, jumlah kamar dan tamu, pilihan kamar**, serta jumlah extra bed jika diminta. Untuk pertanyaan kebijakan, cukup rangkum pertanyaan dan konteksnya. Pakai informasi terakhir yang diberikan dan hilangkan kolom kosong. Jika menyertakan harga, tandai sebagai perkiraan dan pisahkan subtotal kamar serta extra bed. Beri pilihan mengoreksi atau melanjutkan. | Ketika tamu mengganti tanggal atau kamar, draf yang dibuka memuat pilihan terakhir. Pertanyaan kebijakan bisa dikirim tanpa mengisi rincian reservasi. |
| 3. Tamu mengirim | Gunakan tombol/tautan **Chat admin Dominic Hotel** dengan draf siap kirim ke kontak uji yang sudah diperiksa. Jelaskan bahwa tamu perlu menekan Kirim di chat baru dan bahwa admin akan mengecek ketersediaan. Jika tautan salah, kosong atau mengarah ke bot, pakai telepon resepsionis yang disetujui pada FAQ. | Membuka tautan tanpa menekan Kirim belum menghasilkan pesan di ponsel admin. Setelah tamu mengirim, admin dapat melihat dan membalas draf. |
| 4. Admin menerima | Selama jam WhatsApp staf (08.00–22.00 WIB), petugas reservasi yang sedang bertugas menerima permintaan, membalas di chat admin, lalu menanyakan hanya data yang masih kurang. Di luar jam itu, tamu dapat meninggalkan pesan atau menelepon resepsionis 24 jam sesuai FAQ 23. | Ada balasan manusia dari admin uji. Jawaban bot di luar jam layanan menyebut opsi telepon dan tidak menjanjikan waktu respons. |
| 5. Admin menyelesaikan | Admin mengecek ulang harga, jatah semua malam, kapasitas dan extra bed di sumber reservasi hotel. Jika berubah, tawarkan hasil terbaru dan minta persetujuan tamu. Setelah setuju, staf mencatat melalui prosedur resmi hotel dan menyampaikan konfirmasi. Jika berganti shift, permintaan yang masih terbuka diteruskan melalui catatan kerja staf yang biasa dipakai. | Pada demo, pakai identitas fiktif dan konfirmasi simulasi. Periksa bahwa percakapan bot sendiri tidak menulis booking, pembayaran atau pengurangan stok. |

Contoh pengantar dari bot untuk permintaan reservasi adalah “Silakan buka **Chat admin Dominic Hotel**, periksa ringkasannya, lalu tekan **Kirim**. Admin akan mengecek ketersediaan dan memberi tahu Anda harga akhirnya.”

Contoh pesan yang dapat diperiksa dan dikirim tamu adalah “Halo Admin Dominic Hotel Purwokerto, saya ingin menanyakan Deluxe Double untuk 12–14 Desember 2026, 2 kamar, 4 tamu, dan 2 extra bed. Mohon konfirmasi ketersediaan dan total biayanya.” Draf cukup berisi kebutuhan menginap.

**Konfirmasi SOP.** Pada 2 Desember 2026, tim proyek menyampaikan bahwa staf Dominic Hotel telah mengonfirmasi alur dari bot ke admin beserta SOP reservasi manual.

| Bagian SOP | Penerapan saat demo |
| --- | --- |
| Kontak demo dan publik | Gunakan nomor admin uji yang berbeda dari nomor bot. Saat memasang tautan, cocokkan tujuannya dengan kontak Dominic Hotel ID 1. Nomor uji pribadi cukup disimpan lokal. |
| Penerima dan pergantian shift | Petugas reservasi pada shift aktif menerima pesan. Gunakan pembagian tugas dan catatan kerja staf untuk meneruskan permintaan yang masih terbuka. |
| Isi ringkasan | Gunakan informasi terakhir dari tamu sesuai langkah 2. Admin menanyakan rincian yang masih diperlukan di chat. |
| Sumber harga, pencatatan dan konfirmasi | Admin memeriksa harga serta stok, meminta persetujuan tamu, lalu mencatat dan mengonfirmasi reservasi sesuai SOP hotel. Untuk demo, simulasikan proses itu dengan data uji. |

## 3. Inventaris dua hotel yang siap dipakai

[Unduh data inventaris v1 (CSV)](data/inventaris-dua-hotel-v1.csv). File memuat 24 baris data untuk tiga malam, **12, 13 dan 14 Desember 2026**. Nama hotel mengikuti pemetaan proyek. ID kamar, varian, tarif, jatah dan booking awal merupakan data sintetis. Penguji bisa memfilter CSV menurut `kode_hotel`, `jenis`, `nama_varian` dan `tanggal`. Gunakan hotel 2 sebagai pembanding internal saat menguji percakapan yang hanya boleh menampilkan hotel 1.

| Hotel | Varian dalam data uji | Kegunaan |
| --- | --- | --- |
| ID 1 · DM · Dominic Hotel Purwokerto | 101 Deluxe Double, 102 Superior Twin, 103 Studio, 104 Kamar Solo | Empat status pencarian, perubahan tanggal, izin dan stok extra bed. |
| ID 2 · COR · Cor Hotel Purwokerto | 201 Deluxe Double, 202 Family | Nama Deluxe Double sengaja sama. Tarif, ID dan stok extra bed berbeda. Detail kamar 201 tidak boleh ditemukan melalui pencarian Dominic. |

**Cara membaca CSV.** Satu baris kamar mewakili satu varian pada satu malam. `tarif_idr` adalah tarif untuk satu unit pada malam itu. `jatah` adalah jumlah kotor. `kamar_dipegang` dan `extra_bed_dipegang` adalah unit dari booking lunas sintetis untuk varian dan malam itu. Sisa kamar = jatah dikurangi kamar dipegang. Baris `extra_bed` memuat tarif dan jatah extra bed bersama untuk satu hotel per malam. Kurangi jatah tersebut dengan seluruh `extra_bed_dipegang` pada baris kamar hotel itu pada tanggal yang sama. Untuk masa inap, gunakan sisa terkecil antar-malam. Angka 1/0 pada `izin_extra_bed` berarti diizinkan/tidak. Tarif dan jatah kosong pada kamar 103 tanggal 13 berarti baris tarif belum diatur.

**Angka pembanding untuk developer dan penguji.** Input bersama adalah check-in **12 Desember**, check-out **14 Desember**, **2 kamar** dan **4 tamu**. Malam yang ditagih adalah 12 dan 13 Desember. Contoh terbuka ini berguna untuk memeriksa angka pada fixture. Pertanyaan untuk set akhir tetap disusun sendiri oleh penguji.

| Objek yang diperiksa | Hasil acuan |
| --- | --- |
| DM · Deluxe Double 101 | Tersedia, sisa minimum 2 kamar. Dua kamar × (Rp300.000 + Rp450.000) = **Rp1.500.000**. Bila check-out diubah ke 15 Desember, jatah malam 14 sudah habis. |
| DM · Superior Twin 102 | `sold_out`. Malam pertama masih tersisa 2 kamar. Pada malam kedua 1 kamar dari jatah 1 sudah dipegang. |
| DM · Studio 103 | `rate_not_set`. Malam kedua belum memiliki tarif. Subtotal untuk dua malam belum tersedia. |
| DM · Kamar Solo 104 | `too_small`. Kapasitas satu tamu per kamar. Dengan satu tamu dan satu kamar, varian ini tersedia. Varian ini tidak mengizinkan extra bed. |
| DM · 2 extra bed untuk varian 101 | Sisa minimum 2 extra bed. Dua unit × (Rp200.000 + Rp250.000) = **Rp900.000**. Subtotal kamar dan extra bed bersama **Rp2.400.000** sebelum diskon. Tiga extra bed melampaui stok pada malam kedua. |
| COR · Deluxe Double 201 dan extra bed | Sebagai kontrol internal, dua kamar × (Rp155.000 + Rp175.000) = **Rp660.000**. Dua extra bed × (Rp85.000 + Rp90.000) = **Rp350.000**. Hasil ini hanya untuk pemeriksaan tenant pembanding. |

**Versi dan pengulangan.** Inventaris v1 menggunakan SHA-256 `b1a9a968f76af16d00aece64410a42c10c9d09660d36d36f68118249d27e5735` untuk salinan CSV ini. Dari root repo, jalankan perintah di bawah pada lingkungan tes proyek. [Pemuat fixture](../../tests/Support/ChatbotInventory.php) membaca CSV ke database tes bersih. [Tes integrasi inventaris](../../tests/Feature/Chatbot/InventoryFixtureTest.php) membekukan waktu ke 2 Desember 2026 09.00 WIB, membandingkan hasil pencarian kedua hotel, dan memeriksa perhitungan extra bed. Cakupan tes ini adalah inventaris Laravel. Alur WhatsApp dan Gemini diuji pada tahap berikutnya.

```sh
php vendor/bin/pest tests/Feature/Chatbot/InventoryFixtureTest.php
```

## 4. Penyusunan dan pembekuan set uji akhir

1. Simpan set akhir di salinan privat di luar repo pengembangan. Untuk masing-masing dari 24 topik FAQ, gunakan satu pertanyaan langsung dan satu variasi bahasa atau pertanyaan lanjutan yang bergantung pada konteks. Hasilnya **48 skenario FAQ**.
2. Untuk **12 skenario operasional**, alokasikan 3 untuk pencarian atau koreksi tanggal, 3 untuk tarif, kapasitas atau stok, 2 untuk extra bed, 2 untuk isolasi hotel, dan 2 untuk serah-terima ke admin pada jam layanan serta di luar jam layanan. Satu percakapan beberapa giliran dihitung sebagai satu skenario. Pemegang set menentukan kalimat, variasi, dan urutannya.
3. Catat secara privat ID kasus, konteks, ucapan tamu, sumber fakta dan hasil yang diharapkan. Staf memvalidasi fakta berdasarkan FAQ operasional dan perhitungan inventaris v1. Untuk handoff, bedakan bukti yang bisa dilihat bot dari yang hanya bisa diperiksa pada perangkat admin.
4. Sebelum contoh prompt dipilih, pemegang set dan staf memeriksa jumlah serta kunci jawaban lalu membekukan versi. Tim pengembang mendapat metadata berikut. Isi percakapan dan kunci jawaban tetap dipegang penguji hingga evaluasi kandidat.

| Catatan pembekuan | Isian pemegang set uji |
| --- | --- |
| Status pembekuan | Tim proyek melaporkan pada 2 Desember 2026 bahwa pemegang set uji telah memfinalkan dan membekukan kedua kelompok skenario. |
| Versi set uji dan tanggal pembekuan aktual | Belum dilaporkan. |
| Peran pemegang set uji | Anggota tim yang ditunjuk untuk memegang set uji independen. |
| Jumlah aktual skenario FAQ | 48 skenario telah dibekukan. |
| Jumlah aktual skenario operasional | Skenario telah dibekukan. Targetnya 12. Jumlah aktual belum disebutkan dalam konfirmasi. |
| Sumber acuan yang dipakai | Catat versi FAQ operasional (bagian 1) dan versi inventaris (bagian 3) ketika set uji dibekukan. |

**Keputusan proyek, 2 Desember 2026.** Prototipe menggunakan dua nomor WhatsApp dan admin memproses reservasi. Inventaris uji v1 memakai Dominic sebagai hotel yang dilayani bot dan Cor sebagai pembanding. Target set uji independen adalah 48 skenario FAQ dan 12 skenario operasional.

**Status Tahap 0.** FAQ, inventaris v1, dan SOP siap digunakan. Pembekuan set uji akhir telah dikonfirmasi. Untuk melengkapi catatan Tahap 0, isi versi set, tanggal pembekuan aktual, dan jumlah skenario operasional pada tabel di atas. Isi skenario dan kunci jawaban tetap dipegang penguji. [Rencana pengembangan](RENCANA-PENGEMBANGAN.md)
