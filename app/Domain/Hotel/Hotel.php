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
use Spatie\MediaLibrary\HasMedia;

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

    use HasImages;
    use SoftDeletes;

    /** Kode hotel, juga awalan kode booking (misalnya DM-7K3QXM): 2 sampai 10 huruf besar atau angka, diawali huruf. */
    public const string CODE_PATTERN = '/^[A-Z][A-Z0-9]{1,9}$/';

    /** Logo di kepala dan kaki situs serta kartu hotel di beranda grup. */
    public const string LOGO = 'logo';

    /** Foto utama: latar beranda hotel bila belum ada slider, juga gambar saat situs dibagikan. */
    public const string PHOTO = 'landing';

    /** @var array<string, string> jaringan media sosial di kaki situs => nama tampilnya, dalam urutan tampil */
    public const array SOCIAL_NETWORKS = [
        'facebook' => 'Facebook',
        'instagram' => 'Instagram',
        'twitter' => 'Twitter (X)',
        'youtube' => 'YouTube',
    ];

    protected $guarded = ['id'];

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
