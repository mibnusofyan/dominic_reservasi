<?php

declare(strict_types=1);

namespace App\Domain\Member;

use Database\Factories\MemberFactory;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * @property int $id
 * @property string|null $email
 * @property string|null $first_name
 * @property string|null $last_name
 */
class Member extends Authenticatable
{
    /** @use HasFactory<MemberFactory> */
    use HasFactory;

    use SoftDeletes;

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

    protected static function newFactory(): MemberFactory
    {
        return MemberFactory::new();
    }
}
