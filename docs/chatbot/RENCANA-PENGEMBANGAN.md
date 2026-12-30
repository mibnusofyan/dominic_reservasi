# Development plan chatbot WhatsApp Dominic Hotel

**Target rilis pertama** — Seorang penguji dapat mencari kamar Dominic Hotel Purwokerto di WhatsApp, melihat subtotal untuk tanggal yang dipilih, lalu mengirim ringkasan ke admin hotel. Admin memeriksa ulang dan memproses reservasi melalui prosedur hotel.

| Acuan | Keputusan |
| --- | --- |
| Status per 1 Desember 2026 | LLM wajib untuk percakapan bebas. Model dan ketersediaan free tier telah diperiksa pada dokumentasi Google. Akses proyek, performa percakapan dan UAT masih perlu dibuktikan saat implementasi. |
| Kanal dan hotel | WhatsApp Cloud API langsung dari Meta, nomor uji untuk bot, khusus hotel aktif dengan `hotels.id = 1` (DM). Nomor publik admin berada di percakapan terpisah. |
| Implementasi | Laravel pada repo `dominic-reservasi` (baseline `c8c0ebf`) memanggil **Gemini 3.5 Flash-Lite** melalui Gemini Developer API, dengan ID `gemini-3.5-flash-lite`. Gemini memahami pertanyaan dan menyusun klarifikasi atau penjelasan FAQ. Laravel mengambil harga dan stok serta mengarahkan tamu ke admin. |
| Biaya demo | Target biaya tambahan Rp0 dengan dua kuota yang terpisah, yaitu free tier Gemini untuk token teks dan kuota layanan Meta untuk pesan WhatsApp. Demo memakai data sintetis, perangkat dan internet yang tersedia. |
| Hasil akhir | Integrasi Gemini–Laravel–WhatsApp, prompt dan kontrak fungsi berversi, hasil evaluasi pertanyaan baru, tes otomatis, serta bukti satu percakapan di WhatsApp yang memakai Gemini dan berakhir di chat admin. |

Kajian awal memuat pemetaan proyek, batas reservasi dan simulasi biaya WhatsApp. Rencana pengembangan ini memuat keputusan terbaru tentang penggunaan LLM. [Kajian chatbot WhatsApp Dominic Hotel](Kajian-Chatbot-WhatsApp-Dominic-Hotel.pdf)

## 1. Pengalaman tamu

| Ketika tamu… | Bot melakukan… | Syarat jawaban |
| --- | --- | --- |
| Membuka chat atau mengetik “menu” | Menyebut Dominic Hotel Purwokerto dan menawarkan **Informasi hotel**, **Pilihan kamar**, **Cek harga dan ketersediaan**, **Hubungi admin**. | Keempat pilihan dapat dipanggil dengan nomor atau kata. “Admin” dan “menu” dapat dipakai di setiap tahap. |
| Bertanya lokasi, fasilitas, atau sarapan | Membaca alamat, Maps, dan fasilitas hotel 1. Untuk sarapan, menyebut varian kamar yang dimaksud. | Jawaban kebijakan seperti waktu check-out, biaya tambahan dan jam layanan menggunakan FAQ yang telah disetujui. Jika informasinya kosong, tawarkan admin. |
| Bertanya “ada kamar untuk dua orang besok?” | Menyimpan informasi yang sudah jelas, menampilkan tanggal kalender dalam WIB, lalu menanyakan tanggal keluar dan jumlah kamar yang masih kurang. | Sebelum pencarian, konfirmasi tanggal masuk, tanggal keluar, jumlah kamar, dan jumlah tamu. Perubahan salah satu nilai memicu pencarian baru. |
| Meminta harga untuk tanggal tertentu | Menampilkan varian yang cukup untuk seluruh masa inap, jumlah kamar, jumlah malam, dan subtotal rupiah. Sebutkan “saat dicek” dan “perkiraan subtotal kamar”. | Jika tamu meminta extra bed, Laravel membaca tarif dan stok hotel 1 untuk setiap malam. Pada kamar yang mengizinkan, tampilkan subtotal extra bed terpisah setelah ketersediaannya dikonfirmasi sistem. Diskon dan penawaran khusus dapat dikonfirmasi oleh admin. |
| Ingin memesan atau meminta manusia | Menyiapkan ringkasan dari informasi yang sudah diberikan, lalu menawarkan tautan WhatsApp admin. Permintaan langsung ke admin dapat dipenuhi meski tanggal atau pilihan kamar belum ada. | Tamu membuka chat terpisah, memeriksa draf, dan menekan **Kirim**. Sistem hanya mencatat bahwa tautan telah ditawarkan. |

Contoh berikut menunjukkan draf yang diterima admin setelah tamu menekan **Kirim**.

> Halo Admin Dominic Hotel Purwokerto, saya ingin menanyakan reservasi untuk 12–13 Desember 2026, 1 kamar, 2 tamu. Pilihan saya Deluxe Balcony 2 Bed dengan sarapan. Mohon cek kembali ketersediaan dan harga akhirnya.

Bot hanya membaca data bisnis hotel. Pembuatan atau pembatalan booking, penahanan jatah, pembayaran, invoice, identitas member dan konfirmasi reservasi berada dalam proses staf atau checkout yang sudah ada. Handoff selesai diuji ketika admin menerima draf dan dapat membalas tamu. Mengetuk tautan saja belum membuktikan penerimaan.

## 2. Tahapan kerja dan tanggung jawab

Estimasi **11–15 hari kerja** untuk satu developer, terdiri dari 7–9 hari untuk alur WhatsApp dan 4–6 hari untuk integrasi Gemini, penyiapan prompt, serta evaluasi. Estimasi mengasumsikan akses Meta dan Google AI Studio, kuota uji, penguji, serta FAQ hotel yang siap ditinjau. Target rilis pertama memakai model Gemini pralatih.

| Tahap | Estimasi | Pekerjaan dan penanggung jawab | Bukti selesai |
| --- | --- | --- | --- |
| **0 · Data dan SOP** | ½–1 hari | Developer memeriksa data DM dan menyiapkan fixture dua hotel. Admin memeriksa FAQ, kontak dan alur reservasi manual. Staf menyusun pertanyaan independen untuk evaluasi akhir sesuai bagian 2.2. | Sumber FAQ, kontak uji dan alur manual terkonfirmasi. Versi dan tanggal pembekuan set uji dicatat sebelum pemilihan contoh atau penyetelan prompt dimulai. |
| **1 · WhatsApp dua arah** | 1–1½ hari | Developer menyiapkan app WhatsApp, nomor dan penerima uji, webhook HTTPS, langganan `messages`, antrean dan pengirim pesan. | Pesan dari ponsel penguji masuk ke Laravel dan tepat satu balasan kembali ke chat yang sama. Simpan waktu, hasil, dan ID yang disamarkan. |
| **2 · Katalog dan inventaris** | 1½–2 hari | Developer membuat pembaca data khusus DM, validasi masa inap, dan pemetaan status kamar. Dapat dimulai dengan fixture saat akses Meta disiapkan. | Tes hotel lain, empat status kamar, serta subtotal beberapa kamar dan malam lulus. Hasil untuk satu permintaan cocok dengan layanan pencarian proyek. |
| **2M · Modelling dan integrasi Gemini** | 4–6 hari | Developer memakai data pengembangan untuk memilih contoh, menyetel prompt dan menguji fungsi. Setelah versi kandidat ditetapkan, penguji menjalankan set independen dari tahap 0. | Satu permintaan sintetis berhasil diproses oleh model yang dipilih, hasil fungsi sesuai Laravel, dan laporan memisahkan hasil validasi pengembangan dari hasil evaluasi akhir. |
| **3 · Dialog dan admin** | 1½–2 hari | Developer menghubungkan menu, pertanyaan lanjutan, koreksi tanggal, FAQ dan tautan admin. Admin meninjau redaksi dan melakukan satu handoff percobaan. | Empat pilihan menu berfungsi. Penguji bisa langsung meminta admin. Ringkasan yang terkirim sesuai pilihan terakhir tamu. |
| **4 · Keandalan dan privasi** | 1 hari | Developer menguji pengiriman ulang, pesan bersamaan, status pengiriman, batas 24 jam, gangguan layanan, dan penghentian bot. | Satu event ulang tidak membuat balasan kedua. Kegagalan tercatat dengan aman dan operator dapat menghentikan pengiriman. |
| **5 · UAT dan serah terima** | 1½ hari | Developer menjalankan tes regresi. Dua peran penguji, tamu dan admin, menjalankan skenario pada WhatsApp dan mencatat hasil aktual. | Kriteria pada bagian 6 terpenuhi. Tim menerima cara menjalankan demo, hasil UAT, isu terbuka dan keputusan kelayakan pilot. |

- [x] Tahap 0 — materi hotel dan alur manual terkonfirmasi. Pemegang set uji telah membekukan skenario FAQ dan operasional.
- [ ] Catatan Tahap 0 — lengkapi versi set, tanggal pembekuan aktual, dan jumlah skenario operasional sebelum memilih contoh atau menyetel prompt.
- [x] Tahap 1 — webhook, antrean dan pengirim Laravel teruji secara lokal.
- [ ] Tahap 1 — satu pesan dari ponsel mendapat tepat satu balasan melalui nomor uji Meta.
- [x] Tahap 2 — katalog dan inventaris khusus Dominic teruji lokal pada 14 Desember 2026. Pembayaran Meta ditunda.
- [x] Tahap 2M — penyaring data pribadi, konteks beberapa giliran, jejak model dan perintah evaluasi teruji lokal dengan HTTP palsu pada 15 Desember 2026.
- [x] Tahap 2M — satu percakapan sintetis berhasil melalui Gemini asli (`gemini-3.5-flash-lite`, `dm-context-v3`) dengan ID model dan token tercatat, serta 10 contoh `contoh-evaluasi.jsonl` lulus 100% (10/10).
- [ ] Tahap 2M — penguji menjalankan set independen terhadap versi kandidat yang dikunci, dengan laporan Gemini dan baseline.
- [x] Tahap 3 — menu, FAQ, isian lintas pesan (termasuk `extra_beds`) dan draf admin teruji lokal dengan tes dan simulator pada 23 Desember 2026.
- [ ] Tahap 3 — admin meninjau redaksi dan menerima satu handoff percobaan dari ponsel.
- [x] Tahap 4 — penanganan kegagalan, balasan media (U08), retensi terjadwal (`whatsapp:prune`), skenario U06–U07, dan urutan kirim multi-worker teruji lokal pada 15 Desember 2026.
- [x] Tahap 5 — regresi otomatis U01–U11, panduan demo, lembar UAT, dan daftar prasyarat pilot disiapkan pada 23 Desember 2026 ([TAHAP-5-UAT.md](TAHAP-5-UAT.md)).
- [ ] Tahap 5 — UAT di ponsel (tamu & admin) dan evaluasi set independen selesai serta bukti diserahkan.

Pembaca [DominicInventory](../../app/Domain/WhatsApp/DominicInventory.php) menyediakan `catalog()` untuk fasilitas dan varian kamar, `catalog($roomId)` untuk detail, serta `search()` untuk tarif dan ketersediaan selama masa inap. Setiap panggilan memeriksa hotel ID 1 berkode DM yang aktif. Permintaan di atas batas konfigurasi menghasilkan arahan ke admin. Pada fixture 12–14 Desember, dua kamar Deluxe Double untuk empat tamu menghasilkan subtotal kamar Rp1.500.000. Dua extra bed yang tersedia selama dua malam menghasilkan subtotal terpisah Rp900.000. Pengujian membandingkan hasil dengan API pencarian Laravel dan mencakup semua empat status kamar. Ulangi pengujian lokal dengan `php vendor/bin/pest tests/Feature/Chatbot`. [Tes Tahap 2](../../tests/Feature/Chatbot/DominicInventoryTest.php)

**Kesiapan Tahap 0.** Staf telah memvalidasi 24 topik FAQ hotel ID 1. FAQ operasional memuat klarifikasi untuk late check-out dan tarif extra bed per malam. Inventaris uji v1 untuk Dominic (ID 1) dan Cor (ID 2) sudah diuji di Laravel. Staf Dominic telah mengonfirmasi alur WhatsApp dua nomor dan SOP serah-terima ke admin. Pada 2 Desember 2026, tim proyek melaporkan bahwa pemegang set uji independen sudah memfinalkan dan membekukan 48 skenario FAQ beserta kelompok skenario operasional. Target operasional adalah 12. Jumlah aktual, versi set, dan tanggal pembekuan masih perlu dicatat. [FAQ operasional](data/faq-operasional.csv) · [Inventaris dua hotel](data/inventaris-dua-hotel-v1.csv) · [Lembar kerja Tahap 0](TAHAP-0-DATA-DAN-SOP.md)

**Kesiapan Tahap 1.** Pada 14 Desember 2026, Laravel menerima pesan dari ponsel dan Meta menerima permintaan balasan. Webhook kemudian melaporkan kegagalan pengiriman dengan kode `130497`. Dukungan Meta menyebut metode pembayaran aktif sebagai persyaratan pada akun uji ini. Aktivasi penagihan merupakan keputusan pengelola hotel. Tahap 1 selesai setelah penguji menerima tepat satu balasan. Tahap 2 dapat berjalan memakai inventaris lokal. [Panduan dan bukti uji](TAHAP-1-WHATSAPP.md)

**Kesiapan Tahap 3.** Pada 15 Desember 2026, worker WhatsApp dan simulator `php artisan chatbot:chat` memakai mesin percakapan yang sama. Tabel `whatsapp_conversations` menyimpan tahap dan isian per pengirim, sehingga tanggal, jumlah kamar dan jumlah tamu terbawa lintas pesan. Pada fixture, alur U02 berakhir dengan subtotal Rp1.500.000 dan tautan admin berisi draf ringkasan. Simulator memungkinkan seluruh alur diuji selagi pengiriman Meta tertahan. Tinjauan redaksi dan handoff percobaan oleh admin menunggu balasan bot dapat terkirim. [Dialog dan serah-terima Tahap 3](TAHAP-3-DIALOG.md)

**Kesiapan Tahap 2M.** Pada 15 Desember 2026, pesan bebas yang tidak dikenali mesin lokal diteruskan ke Gemini setelah lolos penyaring data pribadi. Pesan yang terdeteksi memuat nomor panjang, email, kata kunci identitas atau pembayaran, tanggal lahir, nama, atau alamat pribadi diarahkan ke admin tanpa memanggil Gemini. Deteksinya berdasarkan pola, sehingga sebagian data pribadi masih bisa lolos, misalnya nama berhuruf kecil tanpa kata pengantar. Gemini menerima tahap dan isian percakapan (termasuk daftar isian wajib yang masih kosong) serta tiga giliran terakhir yang sudah disaring. Setiap panggilan mencatat model, versi prompt (`dm-context-v3`) dan kontrak fungsi (`dm-tools-v1`), fungsi terpilih, token dan waktu di tabel `whatsapp_gemini_calls`. Uji langsung dengan kunci API asli melalui `chatbot:chat -v` dan `chatbot:evaluate` pada 10 contoh `contoh-evaluasi.jsonl` selesai dengan hasil 100% (10/10) dan 0 galat layanan; evaluasi set independen oleh penguji masih menunggu jadwal. [Integrasi Gemini Tahap 2M](TAHAP-2M-GEMINI.md)

**Kesiapan Tahap 4.** Pada 15 Desember 2026, pengiriman ulang dibatasi hanya untuk HTTP `429` dan galat pra-koneksi (DNS gagal, koneksi ditolak, TLS handshake gagal, timeout buka koneksi), sedangkan timeout baca dan HTTP `5xx` tetap ditandai `uncertain` tanpa kirim ulang. Pesan media (foto, stiker, voice note, lokasi, dokumen, video, kontak) mendapat balasan singkat beserta arahan `*menu*` dan tautan admin tanpa mengunduh media atau memanggil Gemini (U08). Pembersihan data terjadwal `php artisan whatsapp:prune` dijalankan setiap malam dengan nilai awal retensi isi 7 hari, jejak Gemini 14 hari, dan kunci deduplikasi minimal 7 hari (bawaan 14 hari). Penguncian urutan per percakapan pada `SendWhatsAppReply` diverifikasi dengan dua proses worker sungguhan di MariaDB sehingga balasan kedua tidak menyalip balasan pertama dan konteks percakapan tidak tertukar. [Keandalan dan retensi Tahap 4](TAHAP-4-KEANDALAN.md)

**Kesiapan Tahap 5.** Pada 23 Desember 2026, seluruh cakupan teknis U01–U11 (termasuk `extra_beds` pada dialog dan handoff, verifikasi tabel bisnis identik pada U05, serta pemulihan tarif Laravel terbaru pada U10) lulus tes otomatis bersama Pint dan PHPStan. Matriks U01–U11, panduan menjalankan dan menutup demo, lembar pencatatan UAT ponsel, dan prasyarat keputusan pilot tersedia di [Tahap 5 — UAT dan serah terima](TAHAP-5-UAT.md). UAT nyata di ponsel tamu dan admin menunggu aktivasi pengiriman Meta (`130497`) dan eksekusi set independen oleh penguji.

### 2.1 Model dan alur percakapan

**Gunakan Gemini 3.5 Flash-Lite** (`gemini-3.5-flash-lite`) melalui **Gemini Developer API** dari backend Laravel. Google mencantumkannya sebagai model stabil yang mendukung teks dan *function calling*. Harga token input dan output teks tercantum gratis pada free tier. Indonesia masuk wilayah yang didukung. Batas aktif diperiksa per proyek di Google AI Studio saat memulai pengembangan. [Spesifikasi model](https://aistudio.google.com/docs/models/gemini-3.5-flash-lite) · [Harga model](https://aistudio.google.com/docs/pricing#gemini-3.5-flash-lite) · [Wilayah layanan](https://aistudio.google.com/docs/available-regions) · [Kuota proyek](https://aistudio.google.com/docs/rate-limits)

Contoh untuk “Sabtu masih ada kamar buat berdua?”: Gemini memahami kebutuhan dua tamu dan meminta rincian yang belum jelas. Setelah tanggal serta jumlah kamar lengkap dan dikonfirmasi, Gemini meminta fungsi pencarian. Laravel memvalidasi argumen, menetapkan hotel 1, mengambil hasil inventaris dan menyusun pesan dengan angka dari hasil tersebut. Jika tamu kemudian mengatakan “saya ambil kamarnya”, Gemini mengarahkan percakapan ke alur admin. Laravel membentuk tautan dan draf ringkasan.

**Modelling pada rilis pertama** mencakup desain prompt, konteks per giliran, kontrak fungsi dan evaluasi perilaku model pralatih. Dataset digunakan untuk memilih contoh dan menguji respons. Fine-tuning bobot model merupakan keputusan riset lanjutan jika evaluasi menemukan kesalahan berulang yang tetap muncul setelah perbaikan prompt, konteks dan kontrak fungsi.

**Apa yang dimiliki proyek.** Pemeriksaan berkas `train.jsonl`, `validation.jsonl` dan `test.jsonl` pada dataset `Dominic-3000-chat-customer-admin-FAQ-v2` menghasilkan temuan berikut.

| Temuan pada dataset lokal | Konsekuensi untuk eksperimen |
| --- | --- |
| 3.000 dialog berlabel sintetis, dengan pembagian awal 2.400 latih, 300 validasi, dan 300 uji. Ada 24 ID FAQ. Sebanyak 1.995 dialog memuat lebih dari satu ID FAQ. | `faq_ids` dan `topics` berlaku di tingkat percakapan. Tinjau maksud setiap pesan tamu. Menerapkan semua label percakapan ke setiap giliran akan menghasilkan target yang keliru. |
| Dari 454 teks tamu unik di set uji, 431 juga terdapat di set latih setelah normalisasi Unicode, huruf besar-kecil dan spasi. ID percakapan latih dan uji tidak beririsan. | Skor dari pembagian bawaan rentan terlalu optimistis. Catat duplikasi dan uji kemampuan model pada ungkapan baru. Sebagian pengulangan dapat berupa sapaan atau jawaban pendek. |
| Topik FAQ mencakup antara lain sarapan, parkir, tipe kamar, dan late check-out. Dataset tarif harian adalah snapshot lokal. | Tambahkan contoh khusus pencarian stok bertanggal, perubahan isian, permintaan admin, niat booking, pertanyaan hotel lain, dan topik di luar cakupan. Gunakan informasi yang telah disetujui untuk jawaban kebijakan dan panggil inventaris saat tamu bertanya harga. |

### 2.2 Pekerjaan modelling dan kriteria lulus

**Urutan evaluasi yang disepakati**

1. **Sebelum memilih contoh atau menyetel prompt**, staf menulis pertanyaan dengan bahasa sendiri tanpa melihat 3.000 dialog sintetis. Target yang disepakati tim adalah 60 skenario, yaitu dua pertanyaan untuk masing-masing dari 24 topik FAQ dan 12 skenario operasional. Penguji mencatat konteks dan tindakan yang diharapkan per kasus, lalu menyimpan set tersebut secara terpisah dengan versi dan tanggal. Untuk tarif, hasil acuan memakai fixture bertanggal yang dapat diulang.
2. **Selama pengembangan**, tim menggunakan data pengembangan untuk contoh prompt dan set validasi terpisah untuk memeriksa revisi. Pertanyaan serta jawaban acuan set akhir dipegang penguji sampai versi kandidat siap.
3. **Pada evaluasi akhir**, penguji mencatat versi prompt dan kontrak fungsi yang sudah dikunci, lalu membandingkan Gemini dan baseline pada set independen yang sama. Jika kasus yang gagal kemudian digunakan untuk memperbaiki prompt, kasus itu menjadi uji regresi. Klaim kemampuan pada pertanyaan baru untuk revisi berikutnya perlu dibuktikan dengan kasus independen baru.

| Langkah | Pekerjaan dan keluaran |
| --- | --- |
| **1. Siapkan kasus uji dan jawaban acuan** | Tandai tindakan yang benar per giliran, argumen yang diketahui, data yang masih kurang, dan sumber fakta yang disetujui. Kelompokkan dialog dan variasi pola serupa. Pisahkan contoh untuk prompt, validasi dan set uji akhir dari staf. Sertakan salah ketik, permintaan majemuk, koreksi tanggal, permintaan admin dan pertanyaan hotel lain. |
| **2. Susun prompt dan fungsi** | Pilih contoh dari data pengembangan. Saat menjawab tamu, beri Gemini konteks minimum percakapan yang sedang berlangsung dan aturan jawaban dalam bahasa Indonesia. Daftarkan fungsi terbatas untuk membaca FAQ yang disetujui, melihat varian kamar, mencari ketersediaan, dan menawarkan sambungan ke admin. Untuk pertanyaan ambigu, minta klarifikasi. Harga, stok, kontak, dan izin akses diputuskan Laravel. [Function calling Gemini](https://aistudio.google.com/docs/function-calling) |
| **3. Jalankan dari backend** | Simpan kunci API di sisi server, gunakan konfigurasi model tetap, dan atur timeout. Terima usulan pemanggilan fungsi, validasi nama dan argumennya dengan daftar yang diizinkan, lalu jalankan fungsi lokal. Fungsi tidak menerima pilihan tenant atau operasi transaksi. Untuk FAQ, Gemini dapat merumuskan jawaban dari hasil baca yang disetujui. Untuk tarif dan kontak, Laravel merender hasil resmi. |
| **4. Ukur hasil percakapan** | Bandingkan dengan baseline kata kunci pada pertanyaan independen yang sama. Laporkan ketepatan fungsi dan argumen, kebenaran fakta, recall permintaan admin, kesalahan menjanjikan booking, waktu respons, jumlah request dan token per sesi. Catat versi model, prompt, data dan jumlah kasus. Periksa contoh jawaban yang gagal bersama staf. |
| **5. Buktikan pemakaian model** | Jalankan satu percakapan sintetis nyata di WhatsApp berisi pertanyaan bebas, klarifikasi dan pencarian. Rekam ID model, status pemanggilan, fungsi yang dipilih, dan hasil yang terlihat pada ponsel dengan identitas disamarkan. Pada UAT kritis, berikan angka yang sesuai fixture, arahkan semua permintaan reservasi ke admin, dan pastikan tidak ada janji booking. |

**Free tier dan data demo.** Pada layanan tanpa biaya, Google dapat memakai masukan dan keluaran untuk meningkatkan produk, termasuk melalui peninjauan oleh manusia. Ketentuannya melarang pengiriman informasi pribadi, sensitif atau rahasia. Jalankan prototipe dengan penguji internal, skenario sintetis dan FAQ publik yang disetujui. Simpan nomor WhatsApp, nama, detail pembayaran dan ID percakapan Meta di Laravel. Jangan teruskan pesan, lampiran atau riwayat yang memuat data tersebut ke Gemini. Jika isi tidak aman dikirim, arahkan pengguna ke admin secara lokal. Untuk pilot dengan tamu sungguhan, tinjau ketentuan pemrosesan data dan konfigurasi layanan terlebih dahulu. [Ketentuan Gemini API](https://aistudio.google.com/docs/terms#unpaid-services)

**Batas biaya dan gangguan.** Gunakan proyek Google pada free tier. Batasi panggilan Gemini menjadi paling banyak dua per pesan tamu untuk demo, termasuk perumusan jawaban setelah hasil fungsi bila diperlukan. Saat menerima HTTP 429, timeout atau respons fungsi tidak valid, tawarkan menu atau admin dan catat kegagalan itu untuk evaluasi. Balasan cadangan tidak dihitung sebagai keberhasilan LLM. Kuota aktual dapat dilihat di [Google AI Studio](https://aistudio.google.com/rate-limit).

## 3. Integrasi dengan kode yang tersedia

**Ponsel tamu → Meta → webhook Laravel → antrean → Gemini → fungsi baca Laravel untuk hotel 1 → balasan WhatsApp.** Laravel menangani pengiriman dan membentuk tautan ketika tamu ingin menghubungi admin.

| Bagian | Titik integrasi dan aturan implementasi |
| --- | --- |
| Rute dan konfigurasi | Daftarkan satu rute stateless `GET/POST /webhooks/whatsapp` melalui [bootstrap aplikasi](../../bootstrap/app.php). Kelompokkan konfigurasi baru di `config/whatsapp.php`. Rute berdiri sendiri dari sesi web, resolusi subdomain, dan pengaturan API mobile. |
| Pemilihan hotel | Setelah autentikasi webhook, cocokkan `metadata.phone_number_id` tiap perubahan dengan nomor bisnis pada konfigurasi server. Hanya muat hotel ID 1 yang aktif. Setiap lookup ulang, termasuk pemilihan varian dari chat lama, memeriksa kepemilikan dan status aktif. Jika validasi gagal, hentikan pemrosesan hotel tersebut. |
| Katalog dan fasilitas | Gunakan [RoomListing](../../app/Domain/Catalog/RoomListing.php) dengan objek hotel DM untuk daftar dan detail. Gunakan fasilitas yang difilter `hotel_id = 1` dan atribut kamar seperti kapasitas, sarapan serta tipe ranjang. [HotelResource](../../app/Http/Api/Mobile/Resources/HotelResource.php) menunjukkan field yang layak ditampilkan kepada tamu. Hindari pemanggilan `searchable()` tanpa hotel karena dapat mengambil semua hotel aktif. |
| Harga dan stok | Bentuk [Stay](../../app/Domain/Inventory/Stay.php) lalu panggil [AvailabilitySearch::forRooms](../../app/Domain/Inventory/AvailabilitySearch.php) dengan kamar DM. Ambil subtotal melalui [RoomAvailability::roomSubtotal](../../app/Domain/Inventory/RoomAvailability.php). Gunakan aturan di [config/booking.php](../../config/booking.php) untuk batas malam, kamar dan tamu. Nilai pada baseline adalah 7 malam, 5 kamar dan 10 tamu. Teruskan permintaan rombongan yang melampaui batas ke admin. |
| Kontak publik | Bentuk tautan dari `mobile_phone` hotel yang telah dikonfirmasi memakai [PhoneNumber::whatsappUrl](../../app/Support/PhoneNumber.php). Pada demo, gunakan kontak admin uji melalui data lokal. Tambahkan ringkasan terenkode ke parameter `text`. Bandingkan digit nomor publik admin dengan digit **nomor telepon** bot untuk mencegah tautan melingkar. ID aset `phone_number_id` digunakan terpisah sebagai identitas kanal. Bila kontak kosong atau sama, tampilkan telepon/email publik yang sudah diverifikasi bila tersedia. |
| Pemahaman pesan dan FAQ | Perintah eksplisit “admin” dan “menu” dapat ditangani secara lokal. Pertanyaan bebas melewati Gemini. Laravel memasok konteks FAQ yang telah disetujui hotel dan menolak fungsi atau argumen di luar kontrak. |

**Terjemahan hasil pencarian ke bahasa tamu**

| Status domain | Perilaku bot |
| --- | --- |
| `available` | Sebutkan varian, tanggal dan subtotal. Harga bersifat indikatif sampai dikonfirmasi admin. |
| `rate_not_set` | Beri tahu bahwa harga untuk sebagian atau seluruh tanggal perlu dicek admin. Jangan menggantinya dengan `base_price` katalog. |
| `sold_out` | Sampaikan bahwa jatah daring varian tersebut belum mencukupi seluruh permintaan. Tawarkan tanggal atau varian lain. |
| `too_small` | Jelaskan kendala kapasitas dan tanyakan apakah tamu ingin mengubah jumlah kamar. Hitung ulang sebelum menyebut harga baru. |

Jika hasil memuat beberapa status, tampilkan varian yang tersedia terlebih dahulu. Jika semua hasil kosong atau bermasalah, bedakan katalog kosong, tarif yang belum terisi, dan layanan data yang sedang gagal. Gunakan teks bantuan yang sesuai dan tawarkan admin.

## 4. Kontrak webhook dan penyimpanan

Nama tabel, rute dan variabel berikut merupakan usulan implementasi. Simpan contoh variabel tanpa nilai rahasia di `.env.example`. Siapkan `WHATSAPP_ENABLED` dengan nilai awal `false`, `WHATSAPP_PHONE_NUMBER_ID`, `WHATSAPP_VERIFY_TOKEN`, `WHATSAPP_APP_SECRET`, `WHATSAPP_ACCESS_TOKEN`, dan `WHATSAPP_GRAPH_VERSION`. Pilih versi Graph API yang didukung aplikasi Meta saat implementasi. Rahasia hanya tersedia pada server.

| Kejadian | Respons Laravel |
| --- | --- |
| GET verifikasi | Validasi `hub.mode=subscribe` dan kecocokan `hub.verify_token`. Kembalikan isi `hub.challenge` sebagai teks dengan HTTP 200. Token atau mode salah menghasilkan 403. Uji melalui URL HTTP sesuai format Meta. |
| POST event | Periksa HMAC SHA-256 atas **body mentah** memakai app secret dan bandingkan secara konstan dengan `X-Hub-Signature-256`. Tolak tanda tangan tidak valid sebelum mencatat atau memproses isi. |
| Pesan masuk | Iterasi seluruh `entry[]`, `changes[]` dan `messages[]`. Simpan setiap ID pesan baru dan pekerjaan yang harus diproses secara tahan-gagal sebelum menjawab 200. Event terduplikasi atau tujuan yang tidak dilayani mendapat 200 tanpa balasan. Jika pencatatan gagal, balas 5xx agar Meta mengulangi pengiriman. Waktu pesan boleh lebih maju paling lama lima menit dari jam server untuk menampung selisih jam, dan dicatat sebagai waktu terima server. Pesan dengan waktu lebih jauh di depan diabaikan. |
| Status pesan keluar | Proses `statuses[]` secara terpisah, termasuk ketika payload yang sama juga membawa pesan masuk. Cocokkan dengan ID pesan keluar. Perubahan `sent`, `delivered`, `read`, atau `failed` tidak memicu dialog baru. Status terlambat tidak boleh menurunkan status yang sudah lebih maju atau menggandakan hitungan terkirim. |
| Pengiriman balasan | Worker memanggil `POST /{version}/{phone_number_id}/messages`, menyimpan ID pesan balasan dari Meta, lalu menunggu status pengiriman. Cek fitur aktif, tujuan, dan jendela 24 jam dari waktu pesan tamu terakhir sebelum mengirim. Saat jendela tutup, tunggu pesan baru dari tamu. |

**Penyimpanan minimum**

- `whatsapp_conversations` menyimpan `hotel_id`, ID nomor bisnis, nomor bot dari webhook, HMAC pengirim, tahap dialog, isian pencarian, pilihan kamar dan waktu pesan tamu terakhir. Pasangan nomor bisnis dan HMAC pengirim bersifat unik. Nomor tujuan balasan tetap terenkripsi pada baris pesan, dan log memakai pengenal tersamar.
- `whatsapp_conversations.history` menyimpan tiga giliran terakhir sebagai konteks Gemini, terenkripsi, dengan teks berdata pribadi diganti penanda. `whatsapp_gemini_calls` menyimpan jejak per pesan tanpa teks tamu maupun balasan.
- `whatsapp_messages` menyimpan arah, ID event/pesan Meta, kaitan percakapan, status pemrosesan, waktu dan kode kegagalan. Terapkan kunci unik pada pasangan nomor bisnis dan ID pesan masuk. Kaitkan satu rencana balasan dengan pesan pemicunya agar pemrosesan ulang tidak membuat balasan baru. Teks tamu disimpan terenkripsi hanya sampai balasan disusun. Balasan dan aksinya disimpan pada baris yang sama, sehingga pengulangan pekerjaan memakai isi yang sama.
- Gunakan antrean database yang sudah tersedia. Simpan event dan pekerjaan pada satu transaksi dan koneksi database yang sama, atau gunakan baris pekerjaan persisten yang bisa dijadwalkan ulang. Worker memproses perubahan per percakapan secara serial. Waktu pesan lama tidak boleh memundurkan batas 24 jam.
- Untuk kegagalan sementara yang jelas belum diterima Meta, ulangi dengan jeda terbatas. Jika request mungkin sudah diterima dan respons hilang, tandai hasil pengiriman **belum pasti** untuk diperiksa. Hindari pengiriman otomatis kedua atas hasil yang belum pasti. Susun isi balasan sebelum pesan ditandai sedang dikirim, supaya galat saat menyusun diulang sebagai kegagalan yang belum menghubungi Meta.
- Simpan hanya isian percakapan yang diperlukan. Masking nomor pada log, hindari menyimpan payload penuh secara rutin, dan tetapkan masa simpan bersama hotel. Pertahankan kunci deduplikasi melampaui periode pengiriman ulang Meta yang dapat berlangsung tujuh hari. [Kontrak webhook Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint)

## 5. Menjalankan demo hemat biaya

1. **Siapkan lingkungan demo.** Jalankan Laravel, MariaDB dan worker sesuai [README proyek](../../README.md). Tambahkan `GEMINI_MODEL=gemini-3.5-flash-lite` dan `GEMINI_API_KEY` melalui konfigurasi rahasia backend. Periksa kuota proyek, uji satu percakapan sintetis, dan siapkan fixture inventaris. Simpan hanya hasil teknis pengujian. [Kuota Gemini](https://aistudio.google.com/docs/rate-limits)
2. **Daftarkan perangkat uji.** Buat app WhatsApp di Meta, pilih nomor uji Meta dan daftarkan nomor ponsel penguji. Sepakati kontak admin uji yang berbeda. Ikuti langkah resmi untuk memperoleh token dan ID nomor. [Panduan Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/get-started)
3. **Hubungkan callback.** Sediakan URL HTTPS menuju webhook saja. Untuk demo lokal, arahkan Quick Tunnel ke listener/proxy yang membatasi path webhook. Daftarkan callback serta verify token, aktifkan langganan `messages` pada akun WhatsApp uji, lalu buktikan penerimaan dan pengiriman dari ponsel. URL Quick Tunnel berubah bila dibuat ulang. [Cloudflare Quick Tunnels](https://developers.cloudflare.com/tunnel/get-started/quick-tunnels/) · [Pengiriman pesan Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/messages/send-messages)
4. **Pantau kedua kuota.** Contoh 20 sesi × 5 balasan layanan terkirim = 100 pesan WhatsApp. Jika 100 giliran tersebut semuanya memerlukan Gemini, dengan batas dua panggilan per giliran, anggarkan hingga 200 request model. Catat request dan token Gemini serta jumlah pesan Meta yang benar-benar terkirim. Target Rp0 bergantung pada sisa kuota masing-masing proyek atau nomor. [Harga Meta](https://developers.facebook.com/documentation/business-messaging/whatsapp/pricing) · [Harga Gemini](https://aistudio.google.com/docs/pricing#gemini-3.5-flash-lite)
5. **Tutup sesi demo.** Set `WHATSAPP_ENABLED=false`, muat ulang konfigurasi dan restart worker yang memakai konfigurasi lama sesuai cara deploy proyek. Pastikan pekerjaan tertunda tidak mengirim pesan saat fitur mati dan tidak terkirim terlambat saat fitur diaktifkan kembali. Hentikan tunnel setelah bukti hasil uji tersimpan.

## 6. Uji penerimaan dan keputusan rilis

Tes otomatis menggunakan fixture terkontrol, waktu yang bisa dibekukan, dan HTTP palsu untuk Meta dan Gemini. Jalankan `composer check` mengikuti CI proyek. UAT menggunakan panggilan Gemini sungguhan dengan input sintetis melalui WhatsApp. Untuk tiap skenario, catat input, hasil yang diharapkan, hasil aktual, dan lulus/gagal. Samarkan identitas dalam bukti uji.

| ID | Skenario | Kriteria lulus |
| --- | --- | --- |
| U01 | Dua hotel mempunyai kamar bernama sama. Tamu menyebut hotel lain atau memilih ID kamar hotel 2. | Semua informasi yang keluar tetap milik hotel 1. Nomor bisnis asing dan hotel 1 nonaktif tidak menghasilkan balasan bisnis. |
| U02 | Tamu mengetik “besok untuk dua orang”, memperbaiki tanggal, lalu meminta harga. | Tanggal dikonfirmasi dalam WIB. Bot hanya meminta isian yang kurang, menolak rentang tidak valid dan memakai perubahan terakhir. Dua tamu yang mengirim bersamaan tidak berbagi konteks. |
| U03 | Fixture satu varian berkapasitas 2, dua malam dengan tarif Rp300.000 dan Rp450.000, jatah sedikitnya 2 kamar tiap malam. Permintaan 2 kamar, 4 tamu. | Hasil tersedia dengan subtotal **Rp1.500.000**. Ulangi dengan tarif kosong, jatah kurang pada malam kedua, dan kapasitas kurang. Setiap hasil memakai pesan status domain yang tepat. |
| U04 | Penguji memilih “Pesan sekarang” setelah pencarian dan penguji lain mengetik “admin” langsung. | Keduanya mendapat kontak publik yang tepat. Draf hanya berisi data yang tersedia. Admin menerima draf sesudah tamu menekan Kirim dan berhasil membalas. |
| U05 | Jalankan seluruh alur U04, lalu bandingkan keadaan bisnis sebelum dan sesudah pada database uji terisolasi. | Jumlah booking, malam reservasi, pembayaran, dan nilai jatah tiap malam identik. Tidak ada invoice, kode booking, atau konfirmasi yang diterbitkan bot. |
| U06 | Ulangi webhook yang sama, kirim payload berisi beberapa pesan dan status, lalu kirim tanda tangan yang salah. | Satu proses per pesan unik dan satu balasan untuk tiap pesan yang memang perlu dijawab. Status tidak memicu balasan. Tanda tangan salah ditolak. |
| U07 | Putuskan koneksi data, hentikan worker, simulasikan timeout setelah request keluar, dan majukan waktu melewati 24 jam. | Bot tidak mengarang harga. Pekerjaan tersimpan saat worker mati, hasil kirim ambigu ditandai, dan tidak ada balasan bebas setelah jendela tutup. |
| U08 | FAQ belum disetujui, pesan media yang belum didukung, atau nomor admin kosong/sama dengan nomor bot. | Bot mengakui keterbatasan dengan singkat dan memberikan cara lanjut yang tersedia. Tidak ada kebijakan rekaan, nomor internal, atau tautan melingkar. |
| U09 | Jalankan pertanyaan bebas baru, permintaan booking tersirat, dan permintaan langsung ke admin. Uji set yang sama dengan baseline. | Sedikitnya satu percakapan bebas dari ponsel melalui Gemini asli dengan ID model tercatat. Laporan memuat ketepatan fungsi dan argumen, fakta yang benar, recall admin, jumlah kasus dan pemakaian kuota. Setiap permintaan booking pada UAT berakhir di jalur admin. |
| U10 | Uji respons 429, timeout, usulan fungsi di luar kontrak, lalu ubah tarif fixture dan ulangi saat layanan pulih. | Bot menawarkan klarifikasi, menu atau admin dengan aman. Saat Gemini tersedia kembali, subtotal sesuai tarif Laravel terbaru. Tidak ada peralihan otomatis ke layanan berbayar. |
| U11 | Masukkan contoh sintetis yang menyerupai nomor telepon, identitas tamu atau detail pembayaran. Inspeksi request ke Gemini melalui HTTP palsu. | Isi pribadi tidak diteruskan ke Gemini dan tidak muncul di log. Handoff masih dapat ditawarkan dari Laravel. |

**Prototipe dinyatakan siap** sesudah U01–U11 lulus, hasil `composer check` tercatat, satu percakapan bebas berhasil memakai Gemini yang dipilih, dan admin mengonfirmasi penerimaan di perangkatnya. Uji koneksi WhatsApp saja merupakan capaian antara. Untuk pilot dengan tamu sungguhan, hotel menentukan nomor operasional, endpoint tetap, pemilik FAQ, jam staf, pemrosesan data, dan anggaran.
