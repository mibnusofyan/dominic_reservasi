<?php

declare(strict_types=1);

namespace App\Domain\Member;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu kode 6 digit yang dikirim ke email lewat aplikasi mobile (MemberAuthCodes). Barisnya dibuat juga untuk email yang
 * tidak menerima kode, supaya jawaban dan jeda kirim ulang tidak membedakan email; baris itu tidak bisa dibuktikan.
 * Dihapus otomatis dua hari setelah dibuat (model:prune, routes/console.php).
 *
 * @property int $id
 * @property AuthCodePurpose $purpose
 * @property string $email
 * @property int|null $member_id
 * @property string $code_hash
 * @property array<string, mixed>|null $payload
 * @property int $attempts
 * @property CarbonInterface $expires_at
 * @property CarbonInterface|null $used_at
 * @property CarbonInterface $created_at
 */
class MemberAuthCode extends Model
{
    use MassPrunable;

    // Baris kode tidak pernah diubah selain percobaan dan waktu dipakai, jadi tanpa updated_at.
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $hidden = ['code_hash', 'payload'];

    /**
     * Kode yang lebih tua dari dua hari: jauh melewati masa berlaku kode dan batas 24 jam kirim ulang pendaftaran.
     *
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subDays(2));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => AuthCodePurpose::class,
            'payload' => 'encrypted:array',
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'used_at' => 'datetime',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }
}
