<?php

declare(strict_types=1);

namespace App\Domain\Member;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Akun login sosial (Google) yang tertaut ke member.
 */
class MemberSocialAccount extends Model
{
    protected $guarded = ['id'];

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
