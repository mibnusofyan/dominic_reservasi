<?php

declare(strict_types=1);

namespace App\Domain\Member;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Negara; data acuan untuk profil member.
 */
class Country extends Model
{
    protected $guarded = ['id'];

    /**
     * @return HasMany<Member, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(Member::class);
    }
}
