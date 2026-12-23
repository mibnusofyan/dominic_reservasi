<?php

declare(strict_types=1);

namespace App\Domain\Hotel;

use App\Domain\Booking\Booking;
use App\Domain\Catalog\Room;
use App\Domain\Catalog\RoomType;
use App\Domain\Inventory\ExtrabedRate;
use App\Domain\Staff\Staff;
use App\Support\HasImages;
use Database\Factories\HotelFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Image\Enums\AlignPosition;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property int $id
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property string|null $address
 * @property string|null $email Email umum hotel, ditampilkan ke tamu.
 * @property string|null $reservation_email Alamat staf reservasi; internal, tidak ditampilkan. Bisa berisi beberapa
 *                                          alamat yang dipisah koma, seperti di situs lama.
 * @property string|null $phone
 * @property string|null $mobile_phone Juga nomor tombol WhatsApp situs, seperti di situs lama.
 * @property string|null $staff_whatsapp_number Nomor WhatsApp petugas; internal, tidak ditampilkan di situs.
 * @property string|null $maps_url
 * @property array<string, array{url?: string, label?: string|null}>|null $social_links
 * @property bool $offers_pickup
 * @property bool $is_active
 * @property int|null $extrabed_default_price Harga extrabed bawaan dari sistem lama; hanya keterangan di kalender
 *                                            extrabed, karena setiap malam kini harus punya tarifnya sendiri.
 * @property int|null $extrabed_default_allotment Jatah extrabed bawaan dari sistem lama, juga hanya keterangan.
 */
class Hotel extends Model implements HasMedia
{
    /** @use HasFactory<HotelFactory> */
    use HasFactory;

    use HasImages {
        registerMediaConversions as private registerBaseMediaConversions;
    }
    use SoftDeletes;

    /** Kode hotel, juga awalan kode booking (misalnya DM-7K3QXM): 2 sampai 10 huruf besar atau angka, diawali huruf. */
    public const string CODE_PATTERN = '/^[A-Z][A-Z0-9]{1,9}$/';

    /** Logo di kepala dan kaki situs serta kartu hotel di beranda grup. */
    public const string LOGO = 'logo';

    /** Ikon warisan impor sistem lama; dipakai sebagai cadangan favicon bila hotel belum punya logo. */
    public const string ICON = 'icon';

    /** Foto utama: latar beranda hotel bila belum ada slider, juga gambar saat situs dibagikan. */
    public const string PHOTO = 'landing';

    /** Nama konversi favicon persegi (192×192 PNG) untuk tab browser dan hasil pencarian Google. */
    public const string FAVICON = 'favicon';

    /** Ukuran sisi favicon persegi (kelipatan 48 px, sesuai syarat Google Search). */
    public const int FAVICON_SIZE = 192;

    /** Ukuran maksimum logo di dalam kanvas favicon agar ada margin aman untuk bingkai bulat Google. */
    private const int FAVICON_CONTENT_SIZE = 168;

    /** @var array<string, string> jaringan media sosial di kaki situs => nama tampilnya, dalam urutan tampil */
    public const array SOCIAL_NETWORKS = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'twitter' => 'Twitter (X)',
        'youtube' => 'YouTube',
    ];

    protected $guarded = ['id'];

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->registerBaseMediaConversions($media);

        // Favicon persegi 192×192 PNG dengan latar putih dan margin tipis agar logo persegi panjang tetap utuh
        // di tab browser (terang maupun gelap) dan di bingkai bulat hasil pencarian Google.
        $this->addMediaConversion(self::FAVICON)
            ->performOnCollections(self::LOGO, self::ICON)
            ->nonQueued()
            ->fit(Fit::FillMax, self::FAVICON_CONTENT_SIZE, self::FAVICON_CONTENT_SIZE, backgroundColor: '#ffffff')
            ->resizeCanvas(self::FAVICON_SIZE, self::FAVICON_SIZE, AlignPosition::Center, false, '#ffffff')
            ->background('#ffffff')
            ->format('png');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'social_links' => 'array',
            'offers_pickup' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return HasMany<HotelDomain, $this>
     */
    public function domains(): HasMany
    {
        return $this->hasMany(HotelDomain::class);
    }

    /**
     * @return HasOne<HotelContent, $this>
     */
    public function content(): HasOne
    {
        return $this->hasOne(HotelContent::class);
    }

    /**
     * Gambar geser beranda, menurut urutannya.
     *
     * @return HasMany<Slider, $this>
     */
    public function sliders(): HasMany
    {
        return $this->hasMany(Slider::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return HasMany<RoomType, $this>
     */
    public function roomTypes(): HasMany
    {
        return $this->hasMany(RoomType::class);
    }

    /**
     * @return HasMany<Room, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(Room::class);
    }

    /**
     * @return HasMany<ExtrabedRate, $this>
     */
    public function extrabedRates(): HasMany
    {
        return $this->hasMany(ExtrabedRate::class);
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Staf yang ditugaskan ke hotel ini.
     *
     * @return BelongsToMany<Staff, $this>
     */
    public function staff(): BelongsToMany
    {
        return $this->belongsToMany(Staff::class, 'hotel_staff')->withTimestamps();
    }

    /**
     * Alamat situs hotel ini: domain utamanya, dengan skema dan port request yang sedang berjalan
     * supaya juga benar di lokal dan staging. Null bila hotel belum punya domain.
     */
    public function url(): ?string
    {
        $domain = $this->domains->firstWhere('is_primary', true) ?? $this->domains->first();

        if ($domain === null) {
            return null;
        }

        $request = request();
        $port = (int) $request->getPort();

        return $request->getScheme().'://'.$domain->host.(in_array($port, [80, 443], true) ? '' : ':'.$port);
    }

    /**
     * Alamat dan jenis berkas favicon hotel dari konversi persegi 192×192 PNG milik logo.
     * Bila konversi belum dibuat untuk logo lama, memakai berkas asli logo sementara. Null bila belum ada logo.
     *
     * @return array{url: string, type: string, sizes: string|null}|null
     */
    public function favicon(): ?array
    {
        $media = $this->faviconMedia();

        if ($media === null) {
            return null;
        }

        if ($media->hasGeneratedConversion(self::FAVICON)) {
            return [
                'url' => $media->getUrl(self::FAVICON),
                'type' => 'image/png',
                'sizes' => self::FAVICON_SIZE.'x'.self::FAVICON_SIZE,
            ];
        }

        return [
            'url' => $media->getUrl(),
            'type' => $media->mime_type !== '' ? $media->mime_type : 'image/png',
            'sizes' => null,
        ];
    }

    /**
     * Lokasi berkas favicon hotel di disk beserta jenis MIME-nya, untuk jawaban /favicon.ico.
     *
     * @return array{path: string, type: string}|null
     */
    public function faviconFile(): ?array
    {
        $media = $this->faviconMedia();

        if ($media === null) {
            return null;
        }

        if ($media->hasGeneratedConversion(self::FAVICON)) {
            $path = $media->getPath(self::FAVICON);

            if (is_file($path)) {
                return ['path' => $path, 'type' => 'image/png'];
            }
        }

        $path = $media->getPath();

        return is_file($path)
            ? ['path' => $path, 'type' => $media->mime_type !== '' ? $media->mime_type : 'image/png']
            : null;
    }

    private function faviconMedia(): ?Media
    {
        return $this->getFirstMedia(self::LOGO) ?? $this->getFirstMedia(self::ICON);
    }

    /**
     * Tautan media sosial yang punya alamat, dalam urutan tampil. Label kosong disimpan sebagai null.
     *
     * @return array<string, array{url: string, label: string|null}>
     */
    public function socialLinks(): array
    {
        $links = [];

        foreach (array_keys(self::SOCIAL_NETWORKS) as $network) {
            $url = trim((string) ($this->social_links[$network]['url'] ?? ''));
            $label = trim((string) ($this->social_links[$network]['label'] ?? ''));

            if ($url !== '') {
                $links[$network] = ['url' => $url, 'label' => $label === '' ? null : $label];
            }
        }

        return $links;
    }

    /**
     * Alamat penerima email booking untuk staf hotel: setiap alamat sah di kolom reservation_email (dipisah koma,
     * titik koma, atau spasi), tanpa yang ganda. Bila tidak ada yang sah, email umum hotel.
     *
     * @return list<string>
     */
    public function reservationRecipients(): array
    {
        foreach ([$this->reservation_email, $this->email] as $field) {
            $addresses = [];

            foreach (preg_split('/[\s,;]+/', (string) $field, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $address) {
                if (filter_var($address, FILTER_VALIDATE_EMAIL) !== false) {
                    $addresses[mb_strtolower($address)] ??= $address;
                }
            }

            if ($addresses !== []) {
                return array_values($addresses);
            }
        }

        return [];
    }

    protected static function newFactory(): HotelFactory
    {
        return HotelFactory::new();
    }
}
