<?php

declare(strict_types=1);

namespace App\Domain\Staff;

use App\Domain\Hotel\Hotel;
use App\Notifications\StaffResetPassword;
use App\Support\HasImages;
use Database\Factories\StaffFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\MediaLibrary\HasMedia;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $first_name
 * @property string|null $last_name
 * @property string $email
 * @property bool $is_active
 */
class Staff extends Authenticatable implements HasMedia
{
    /** @use HasFactory<StaffFactory> */
    use HasFactory;

    use HasImages;
    use HasRoles;
    use Notifiable;
    use SoftDeletes;

    public const string SUPER_ADMIN = 'super-admin';

    protected $table = 'staff';

    /** Guard yang dipakai paket permission untuk role dan permission staf. */
    protected string $guard_name = 'staff';

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'birth_date' => 'date',
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    /**
     * Hotel yang ditugaskan kepada staf ini.
     *
     * @return BelongsToMany<Hotel, $this>
     */
    public function hotels(): BelongsToMany
    {
        return $this->belongsToMany(Hotel::class, 'hotel_staff')->withTimestamps();
    }

    public function isSuperAdmin(): bool
    {
        return $this->hasRole(self::SUPER_ADMIN);
    }

    /**
     * Staf sudah membuat password, jadi bisa masuk. Akun baru dan akun hasil impor belum punya password sampai stafnya
     * membuatnya lewat tautan di email.
     */
    public function hasPassword(): bool
    {
        return $this->password !== null;
    }

    /**
     * Hotel yang boleh dibuka staf ini di panel admin, hotel aktif lebih dulu. Super admin membuka semua hotel, juga hotel
     * nonaktif, misalnya hotel baru yang masih disiapkan; staf lain hanya hotel aktif yang ditugaskan kepadanya.
     *
     * @return Collection<int, Hotel>
     */
    public function accessibleHotels(): Collection
    {
        $query = $this->isSuperAdmin() ? Hotel::query() : $this->hotels()->where('hotels.is_active', true);

        return $query->orderByDesc('hotels.is_active')->orderBy('hotels.id')->get();
    }

    public function canAccessHotel(Hotel $hotel): bool
    {
        return $this->accessibleHotels()->contains('id', $hotel->id);
    }

    /**
     * Tautan pengaturan password staf mengarah ke panel admin, bukan ke situs publik.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new StaffResetPassword($token));
    }

    public function fullName(): string
    {
        return trim($this->first_name.' '.($this->last_name ?? ''));
    }

    protected static function newFactory(): StaffFactory
    {
        return StaffFactory::new();
    }
}
