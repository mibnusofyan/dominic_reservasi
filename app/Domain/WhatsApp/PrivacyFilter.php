<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Penyaring data pribadi sebelum teks tamu diteruskan ke Gemini atau disimpan sebagai riwayat percakapan.
 *
 * Penyaring bersifat heuristik dan sengaja berhati-hati: nomor panjang (telepon, NIK, kartu, rekening), email,
 * kata kunci identitas atau pembayaran yang disertai angka, kata sandi/OTP, tanggal lahir, nama dan alamat pribadi.
 * Tanggal menginap, jam, jumlah, dan harga rupiah tidak dianggap data pribadi. Teks yang tertahan tidak dikirim ke
 * Gemini dan tamu diarahkan ke admin secara lokal.
 *
 * Nama tanpa kata seperti "nama saya" atau "atas nama" hanya dikenali dari huruf besarnya, sehingga "saya rangga" tetap
 * lolos. Sebaliknya, pesan pendek seperti "Kolam Anak" bisa ikut tertahan bila katanya tidak ada di daftar kata umum.
 */
final class PrivacyFilter
{
    /** Pengganti teks tamu yang tertahan di riwayat percakapan. */
    public const string PLACEHOLDER = '[pesan berisi data pribadi, tidak diteruskan]';

    private const string DAY = '(?:0?[1-9]|[12]\d|3[01])';

    private const string MONTH = '(?:0?[1-9]|1[0-2])';

    private const string MONTH_NAME = '(?:jan|feb|peb|mar|apr|mei|may|jun|jul|agu|agt|ags|aug|sep|okt|oct|nov|nop|des|dec)\p{L}*';

    /** Tanggal lengkap yang sah. Potongan nomor seperti 08-12-3456 atau 08-12-34-56 bukan tanggal. */
    private const string DATE = '(?:(?:19|20)\d{2}-'.self::MONTH.'-'.self::DAY.'|'.self::DAY.'(\s?[\/.\-]\s?)'.self::MONTH.'\g{-1}(?:(?:19|20)\d{2}|\d{2}(?!\g{-1}\d)))(?!\d)';

    /** Tahun yang terlalu lama untuk tanggal menginap, sehingga tanggalnya dianggap tanggal lahir. */
    private const string PAST_YEAR = '(?:19\d{2}|20[01]\d)';

    /** Dihapus sebelum mencari nomor, supaya "20/12/2026 - 22/12/2026" atau "Rp1.500.000" tidak terbaca sebagai nomor. */
    private const array NOT_NUMBERS = [
        '/(?<![\d\/.\-])'.self::DAY.'\/'.self::MONTH.'(?![\d\/])/u',
        '/(?<!\d)(?<!\d[\/.\-])(?:'.self::DAY.'\s*\p{Pd}\s*)?'.self::DATE.'(?:\s*[\p{Pd}\/]\s*'.self::DATE.')*/u',
        '/(?<![\d.:])(?<!\d\s)(?:[01]?\d|2[0-4])[.:][0-5]\d(?![.:]?\d)/u',
        '/\brp\.?\s?[\d.,]+/u',
    ];

    /** Pola menurut jenisnya, untuk teks berhuruf kecil. "number" dan "identity" dicari sesudah tanggal, jam dan harga dihapus. */
    private const array PATTERNS = [
        'email' => ['/[\p{L}\p{N}._%+-]+@[\p{L}\p{N}-]+(?:\.[\p{L}\p{N}-]+)+/u'],
        'number' => [
            // Sepuluh angka atau lebih, boleh dipisah satu spasi, titik atau tanda hubung: telepon, NIK, kartu, rekening.
            '/\+?\d(?:[\s.\-]?\d){9,}/u',
            // Telepon yang diawali 0, 62 atau +kode negara, dengan pemisah bebas: "0812 - 3456 - 7890", "(0281) 555-6175".
            '/(?<!\d)(?<!\d[.,])(?:\+\s?\d{1,3}|62|0)(?:[\s.\p{Pd}()\[\]\/_*=]{0,5}\d){8,}/u',
            // Nomor telepon lokal tanpa kode wilayah.
            '/\b(?:telp|tlp|telepon|telpon|hp|wa|whatsapp)\b\D{0,20}\d(?:[\s.\-]?\d){5,}/u',
        ],
        'credential' => ['/\b(?:password|passwd|kata\s+sandi|kode\s+otp|otp|cvv|cvc|pin\s+atm|kode\s+verifikasi)\b/u'],
        'identity' => ['/\b(?:nik|ktp|paspor|passport|npwp|sim|rekening|rek|norek|kartu|card|va|virtual\s+account)\b\D{0,25}\d{3,}/u'],
        'birth' => [
            '/\b(?:tanggal|tgl|tempat)\s+lahir\b/u',
            '/'.ChatParser::BORN.'(?:\d{1,2}\s*[\/.\-\s]\s*\d{1,2}|\d{1,2}\s+'.self::MONTH_NAME.'|(?<=tanggal\s|tgl\s)\d{1,2}|(?:19|20)\d{2}|\d{6,8})\b/u',
            // Tanggal lengkap di masa lalu yang jauh, dengan atau tanpa kata "lahir".
            '/\b\d{1,2}(?:\s*[\/.\-]\s*\d{1,2}\s*[\/.\-]\s*|\s+'.self::MONTH_NAME.'\s+)'.self::PAST_YEAR.'\b/u',
            '/\b'.self::PAST_YEAR.'-\d{1,2}-\d{1,2}\b/u',
            '/(?<![\d\/.\-])'.self::DAY.'([\/.\-])'.self::MONTH.'\1[4-9]\d(?![\d\/.\-])/u',
        ],
        'name' => ['/\b(?:nama\s+(?:saya|sy|aku|lengkap|tamu|pemesan)|nama\s+(?:istri|suami|anak|teman)\s+(?:saya|sy|aku)|nama\s*[:=]|namaku|my\s+name|atas\s+nama|a\.\s?n|a\/n|saya\s+bernama|perkenalkan,?\s+(?:saya|sy|aku|nama))(?!\p{L})/u'],
        'address' => [
            '/\b(?:alamat\s+(?:saya|sy|aku|ktp|kantor|rumah(?!\s+(?:sakit|makan))|lengkap\s+(?:saya|sy))|alamatku|alamat\s*[:=]|rumah\s+saya\s+di)(?!\p{L})/u',
            // Jalan atau permukiman yang diikuti nomor rumah, blok, RT atau RW.
            '/\b(?:jln?|jalan|gg|gang|perum|perumahan|komplek|kompleks|dusun|desa)\b(?:(?!\bkamar\b)[^\d?!\n]){2,60}?(?:\d{1,3}[\s,.]+)?\b(?:no|nomor|nomer|blok|rt|rw)\b[\s.:]*(?:\p{L}{1,2}[\s\/.\-]?)?\d/u',
            // "Jl. Melati 12" dan "tinggal di jalan Melati 12", tetapi bukan "jalan kaki 10 menit".
            '/\b(?:jln?|(?:rumah|tinggal|domisili|jemput|antar)\b[^\n]{0,20}?\bjalan)\b(?:[\s.]+(?!(?:tanggal|tgl|jam|pukul)\b)\p{L}[\p{L}\'’\-]*){1,5}\s+\d{1,4}\p{L}?\b(?!\s*(?:menit|jam|km|meter|m|orang|kamar|malam|hari|arah|'.self::MONTH_NAME.')\b)/u',
            '/\brt\b[\s.:]*\d{1,3}\W{0,4}\brw\b[\s.:]*\d/u',
        ],
    ];

    /** Satu kata nama: "Baskoro" atau "BASKORO". Singkatan pendek seperti WNI bukan nama. */
    private const string NAME = '\p{Lu}(?:\p{Ll}[\p{L}\'’]*|\p{Lu}{3,})(?![\p{L}\p{N}])';

    private const string TITLE = '(?:pak|bu|bapak|ibu|mas|mbak|mba|sdr|sdri|tn|ny|dr|drg|prof|hj)\.?';

    private const string GREETING = '(?:halo|hallo|hai|hi|pagi|siang|sore|malam|permisi|salam)';

    /** Kata pengantar; satu kata berhuruf besar sesudahnya dianggap nama. */
    private const string INTRODUCTION = '(?:(?<![\p{L}\p{N}])(?i:(?:saya|sy|aku),?|nama|an\.?|(?:tamu|pemesan)(?:nya)?\s*:?|i\'m|i\s+am|this\s+is'
        .'|(?:untuk|dengan|dari|ke|oleh|sama|kata|punya|hubungi)\s+'.self::TITLE.')'
        // "ini" hanya memperkenalkan orang di awal kalimat atau sesudah sapaan: "hari ini Restoran buka?" bukan perkenalan.
        .'|(?:^|[^\p{L}\p{N}\s]\s*|(?i:'.self::GREETING.'|kak)\s+)(?i:ini|dengan))';

    /** Kata yang bisa berhuruf besar di chat tetapi bukan nama orang. Akhiran "nya" boleh menempel. */
    private const string COMMON_WORDS =
        // sapaan dan kata ganti
        'halo hallo hai hello hi dear hormat selamat pagi siang sore malam permisi assalamualaikum assalamu alaikum waalaikumsalam '
        .'warahmatullahi wabarakatuh salam shalom terima kasih terimakasih makasih thanks thank you good morning evening night happy merry '
        .'christmas natal lebaran idul fitri new year weekend maaf mohon tolong saya sy aku kami kita anda kamu dia mereka kak kakak min admin '
        .'mas mbak mba pak bapak bu ibu om tante cs bot customer service staf satpam manajer manager sopir pemilik bos '
        // kata tanya, penghubung dan keterangan
        .'apa apakah siapa kapan mana dimana kemana kenapa mengapa bagaimana gimana berapa ini itu yang dan atau dari di ke untuk buat dengan '
        .'sama tanpa kalau kalo jika bila karena jadi juga lagi saja aja ya iya yes no oke ok okay baik siap sip mantap noted senang benar beneran '
        .'betul penting baru ternyata via lewat sudah udah belum masih akan mau ingin sedang pernah tidak nggak ngga gak ga bukan hanya cuma harus '
        .'boleh bisa dapat ada semua sekitar dekat jauh lebih paling sangat banyak sedikit sendiri sekeluarga keluarga rombongan berdua bertiga '
        .'berempat sekarang nanti tadi kemarin besok lusa hari minggu bulan tahun jam menit '
        // keadaan dan kegiatan tamu
        .'kira kira-kira numpang kebetulan tanya bertanya minta cari pesan memesan booking book reservasi pilih ambil lihat cek check checkin '
        .'checkout menginap nginap inap bawa bayar pembayaran transfer kirim datang tiba sampai turun keluar masuk pulang butuh perlu pakai punya '
        .'umur cancel batal pembatalan ubah ganti tambah telepon hubungi kabari info informasi lupa kehilangan ketinggalan telat terlambat tunggu '
        .'menunggu rencana berencana tertarik setuju suka puas kecewa bingung kesulitan kesasar nyasar alergi vegetarian vegan hamil sakit '
        .'difabel muslim islam kristen katolik hindu buddha mahasiswa karyawan pegawai dosen guru perusahaan kantor aplikasi website online link '
        .'foto video voucher banget recommended bersih kotor rusak mati bocor berisik hangat '
        // istilah hotel
        .'dominic cor dm hotel kamar room rooms only bed double single twin triple queen king superior deluxe standard standar family suite balcony '
        .'balkon junior garden grand villa cottage executive president panoramic studio living extra extrabed kasur tambahan ranjang sprei bantal '
        .'lantai lift view city water heater hair dryer welcome drink cover private area free paket package wedding honeymoon harga tarif biaya murah promo diskon deposit refund invoice bukti nota '
        .'sarapan breakfast lunch dinner makan makanan minum teh kopi coffee cafe resto restoran kolam renang swimming pool parkir wifi wi fi internet '
        .'laundry handuk sabun ac air panas dingin mandi tv kulkas mushola musala ruang rapat meeting convention hall acara lobby lobi rooftop '
        .'resepsionis receptionist early late tamu orang dewasa anak bayi hewan kucing anjing rokok merokok smoking non antar jemput layanan '
        .'fasilitas kebijakan kontak darurat nomor alamat lokasi peta tipe jenis daftar pilihan menu '
        // pembayaran, layanan lain dan tempat
        .'bank bca bri bni mandiri qris kartu kredit debit cash tunai dana ovo gopay traveloka agoda tiket google maps grab gojek whatsapp instagram '
        .'stasiun terminal bandara alun alun-alun curug telaga pancuran taman hutan menara museum mall supermall park small world wisata masjid gereja rumah kampus universitas university kota kabupaten kecamatan '
        .'jalan purwokerto banyumas baturraden jawa barat timur utara selatan tengah '
        // waktu dan angka
        .'senin selasa rabu kamis jumat sabtu ahad januari februari maret april mei juni juli agustus september oktober november desember '
        .'satu dua tiga empat lima enam tujuh delapan sembilan sepuluh';

    public function __construct(private readonly ChatParser $parser) {}

    /** Jenis data pribadi pertama yang ditemukan, atau null bila teks aman diteruskan. */
    public function check(string $text): ?string
    {
        // Karakter tak terlihat, misalnya pada nomor yang disalin dari kontak, tidak boleh memutus pola.
        $text = (string) preg_replace('/\p{Cf}+/u', '', mb_scrub($text));
        $lower = mb_strtolower($text);
        $numbers = (string) preg_replace(self::NOT_NUMBERS, ' ', $lower);
        foreach (self::PATTERNS as $kind => $patterns) {
            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $kind === 'number' || $kind === 'identity' ? $numbers : $lower) === 1) {
                    return $kind;
                }
            }
        }

        // Kata "lahir" di belakang tanggal, misalnya "17 Agustus hari lahir saya", dikenali oleh pembaca tanggal.
        if ($this->parser->hasBirthDate($text)) {
            return 'birth';
        }

        return self::hasCapitalizedName($text) ? 'name' : null;
    }

    /** Teks yang aman disimpan di riwayat: teks asli, atau pengganti bila memuat data pribadi. */
    public function safe(string $text): string
    {
        return $this->check($text) === null ? $text : self::PLACEHOLDER;
    }

    /**
     * Nama yang tampak dari huruf besarnya: satu kata sesudah kata pengantar, atau dua sampai empat kata yang mengisi satu
     * baris. Pada pesan yang umumnya berhuruf kecil, dua kata sesudah sapaan atau di awal dan akhir kalimat juga dianggap
     * nama, misalnya "Baskoro Adhiyaksa, mau tanya". Pesan Yang Ditulis Seperti Ini tidak memberi petunjuk itu.
     */
    private static function hasCapitalizedName(string $text): bool
    {
        $word = '(?:'.self::NAME.'|\p{Lu}\.)';
        $name = "({$word}(?:\\s+{$word}){1,3})";
        $patterns = [
            '/'.self::INTRODUCTION.'(?!\p{L})\s*(?:(?i:'.self::TITLE.')\s+)?(?:\p{Lu}\.\s*){0,2}('.self::NAME.')/um',
            '/^(?:\d{1,2}[.)]|[^\p{L}\p{N}])*+'.$name.'[^\p{L}\p{N}]*$/um',
        ];
        if (preg_match_all('/(?<!\p{L})\p{Ll}/u', $text) >= preg_match_all('/(?<!\p{L})\p{Lu}/u', $text) - 2) {
            $patterns[] = '/(?<!\p{L})(?i:'.self::GREETING.'|kak|min|admin|booking|reservasi|pesanan)\s+'.$name.'/u';
            $patterns[] = '/^'.$name.'\s*[,.;:]/um';
            $patterns[] = '/[,.;:]\s+'.$name.'[^\p{L}\p{N}]*$/um';
        }
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $text, $matches);
            foreach ($matches[1] as $words) {
                if (array_filter(explode(' ', (string) preg_replace('/\s+/u', ' ', $words)), self::isCommonWord(...)) === []) {
                    return true;
                }
            }
        }

        return false;
    }

    private static function isCommonWord(string $word): bool
    {
        $word = mb_strtolower($word);

        return array_intersect([$word, preg_replace('/-?nya$/u', '', $word)], explode(' ', self::COMMON_WORDS)) !== [];
    }
}
