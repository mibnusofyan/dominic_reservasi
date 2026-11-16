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
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $mobile_phone Juga nomor tombol WhatsApp situs, seperti di situs lama.
 * @property string|null $staff_whatsapp_number Nomor WhatsApp petugas; internal, tidak ditampilkan di situs.
 * @property string|null $maps_url
 * @property array<string, array{url?: string, label?: string|null}>|null $social_links
 * @property bool $is_active
 */
class Hotel extends Model implements HasMedia
{
    /** @use HasFactory<HotelFactory> */
    use HasFactory;

    use HasImages;
    use SoftDeletes;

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

    protected static function newFactory(): HotelFactory
    {
        return HotelFactory::new();
    }
}
