<?php

declare(strict_types=1);

namespace App\Domain\Member;

use App\Domain\Booking\Booking;
use App\Domain\Hotel\Hotel;
use App\Notifications\MemberResetPassword;
use App\Notifications\MemberVerifyEmail;
use Database\Factories\MemberFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * @property int $id
 * @property string|null $email
 * @property string|null $password
 * @property string|null $legacy_password MD5 dari sistem lama; dikosongkan begitu member pertama kali masuk.
 * @property string|null $first_name
 * @property string|null $last_name
 * @property string|null $phone
 * @property int|null $country_id
 * @property bool $accepts_marketing
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $joined_at
 * @property int|null $created_by_hotel_id hotel yang stafnya menambahkan member ini di panel admin
 */
class Member extends Authenticatable implements MustVerifyEmail
{
    /**
     * Token Bearer aplikasi mobile (guard "mobile").
     *
     * @use HasApiTokens<PersonalAccessToken>
     */
    use HasApiTokens;

    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    use Notifiable;
    use SoftDeletes;

    /** Panjang minimal password member (matriks fitur B-01). */
    public const int MIN_PASSWORD_LENGTH = 8;

    /** Bentuk nomor telepon yang diterima: angka, boleh diawali plus, dengan spasi dan tanda baca umum. */
    public const string PHONE_PATTERN = '/^\+?\(?[0-9][0-9 ().-]{6,}$/';

    protected $guarded = ['id'];

    protected $hidden = ['password', 'legacy_password', 'remember_token'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'accepts_marketing' => 'boolean',
            'email_verified_at' => 'datetime',
            'joined_at' => 'date',
        ];
    }

    /**
     * Email selalu disimpan dalam huruf kecil tanpa spasi, supaya pemeriksaan unik tidak terkecoh.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function email(): Attribute
    {
        return Attribute::make(
            set: static fn (?string $value): ?string => $value === null ? null : strtolower(trim($value)),
        );
    }

    /**
     * Mengirim tautan pengaturan password. Alamatnya dibuat sekarang, di dalam permintaan member, supaya
     * mengarah ke situs yang sedang dibuka; bahasa email mengikuti bahasa yang sedang dipilih.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification($token): void
    {
        $url = route('password.reset', ['token' => $token, 'email' => $this->getEmailForPasswordReset()]);

        $this->notify((new MemberResetPassword($url))->locale(app()->getLocale()));
    }

    /**
     * Mengirim tautan verifikasi email. Seperti tautan reset password, alamatnya dibuat sekarang supaya mengarah
     * ke situs yang sedang dibuka, dan bahasanya mengikuti bahasa yang sedang dipilih. Tautan memuat hash
     * email, sehingga tidak berlaku lagi bila email diganti.
     */
    public function sendEmailVerificationNotification(): void
    {
        $url = URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes((int) config('auth.verification.expire', 60)),
            ['id' => $this->getKey(), 'hash' => sha1((string) $this->getEmailForVerification())],
        );

        $this->notify((new MemberVerifyEmail($url))->locale(app()->getLocale()));
    }

    /**
     * Tautan bertanda tangan untuk berhenti menerima email promosi (matriks fitur B-11), untuk email massal
     * yang dibuat kelak (D-05). Tidak kedaluwarsa, karena tautan di email lama tetap harus berfungsi.
     */
    public function unsubscribeUrl(): string
    {
        return URL::signedRoute('unsubscribe.show', ['member' => $this->getKey()]);
    }

    /**
     * Member yang boleh dilihat staf sebuah hotel (matriks fitur E-19): tamu yang pernah booking di hotel itu, apa pun
     * status booking-nya, dan member yang ditambahkan staf hotel itu sendiri sebelum booking pertamanya.
     *
     * @return Builder<self>
     */
    public static function guestsOf(Hotel $hotel): Builder
    {
        return self::query()->where(function (Builder $query) use ($hotel): void {
            $query->whereHas('bookings', fn (Builder $bookings) => $bookings->where('hotel_id', $hotel->id))
                ->orWhere('created_by_hotel_id', $hotel->id);
        });
    }

    /**
     * Nama yang ditampilkan di situs: nama lengkap, atau email bila nama kosong.
     */
    public function displayName(): string
    {
        $name = trim(($this->first_name ?? '').' '.($this->last_name ?? ''));

        return $name !== '' ? $name : (string) $this->email;
    }

    /**
     * Nama yang tampil bersama ulasan di situs: kata pertama nama depan dan inisial kata terakhir nama, misalnya
     * "Budi S.", supaya nama lengkap tamu tidak tersebar. Tanpa nama sama sekali, "Tamu" dalam bahasa yang dipilih.
     */
    public function publicName(): string
    {
        $words = preg_split('/\s+/u', trim(($this->first_name ?? '').' '.($this->last_name ?? '')), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return __('site.home.review.guest');
        }

        $last = count($words) > 1 ? ' '.mb_strtoupper(mb_substr((string) end($words), 0, 1)).'.' : '';

        return $words[0].$last;
    }

    /**
     * Member sudah punya password untuk masuk dengan email. Member yang hanya masuk lewat Google tidak punya password;
     * member lama yang belum pernah masuk dengan password masih menyimpan MD5-nya.
     */
    public function hasPassword(): bool
    {
        return $this->password !== null || $this->legacy_password !== null;
    }

    /**
     * @return BelongsTo<Country, $this>
     */
    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class);
    }

    /**
     * @return BelongsTo<Hotel, $this>
     */
    public function createdByHotel(): BelongsTo
    {
        return $this->belongsTo(Hotel::class, 'created_by_hotel_id');
    }

    /**
     * @return HasMany<MemberSocialAccount, $this>
     */
    public function socialAccounts(): HasMany
    {
        return $this->hasMany(MemberSocialAccount::class);
    }

    /**
     * @return HasMany<Booking, $this>
     */
    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }

    protected static function newFactory(): MemberFactory
    {
        return MemberFactory::new();
    }
}
