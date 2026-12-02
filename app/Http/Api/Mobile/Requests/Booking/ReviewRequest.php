<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Requests\Booking;

use App\Domain\Member\Member;
use App\Http\Api\Mobile\Requests\MobileRequest;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ErrorCode;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Isian POST /me/bookings/{code}/review (docs/mobile/KONTRAK-API.md §6.2), dengan aturan formulir ulasan situs
 * (ReviewController): penilaian bilangan bulat 1–5 dan komentar opsional paling panjang config booking.max_review_comment.
 * Spasi di awal dan akhir dibuang, dan komentar kosong menjadi null, oleh middleware global yang sama dengan situs.
 */
final class ReviewRequest extends MobileRequest
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'rating' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:'.(int) config('booking.max_review_comment')],
        ];
    }

    public function member(): Member
    {
        $member = $this->user('mobile');

        return $member instanceof Member ? $member : throw new ApiError(ErrorCode::Unauthenticated);
    }

    public function rating(): int
    {
        return (int) $this->validated('rating');
    }

    public function comment(): ?string
    {
        $comment = $this->validated('comment');

        return is_string($comment) ? $comment : null;
    }
}
