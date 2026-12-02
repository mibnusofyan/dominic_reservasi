<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Kunci Idempotency-Key yang pernah dipakai member di endpoint yang membuat data (middleware Idempotent). Menyimpan
 * jawaban pertama yang berhasil, supaya kiriman ulang mendapat jawaban yang sama persis.
 *
 * @property int $id
 * @property int $member_id
 * @property string $key
 * @property string $endpoint
 * @property string $request_hash
 * @property string $state processing atau completed
 * @property int|null $response_code
 * @property string|null $response_body
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class IdempotencyKey extends Model
{
    use MassPrunable;

    public const string PROCESSING = 'processing';

    public const string COMPLETED = 'completed';

    /** Kunci disimpan 24 jam; aplikasi memakai kunci baru untuk setiap pesanan. */
    public const int KEEP_HOURS = 24;

    protected $table = 'api_idempotency_keys';

    protected $guarded = ['id'];

    /**
     * @return Builder<self>
     */
    public function prunable(): Builder
    {
        return self::query()->where('created_at', '<', now()->subHours(self::KEEP_HOURS));
    }
}
