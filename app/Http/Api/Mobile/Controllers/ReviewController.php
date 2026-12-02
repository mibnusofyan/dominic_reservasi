<?php

declare(strict_types=1);

namespace App\Http\Api\Mobile\Controllers;

use App\Domain\Member\Review;
use App\Domain\Member\ReviewStatus;
use App\Http\Api\Mobile\Requests\Booking\ReviewRequest;
use App\Http\Api\Mobile\Resources\ContentResource;
use App\Http\Api\Mobile\Support\ApiError;
use App\Http\Api\Mobile\Support\ApiResponse;
use App\Http\Api\Mobile\Support\ErrorCode;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;

/**
 * Ulasan dari riwayat booking (keputusan M-12; docs/mobile/KONTRAK-API.md §6), dengan alur formulir ulasan situs
 * (App\Http\Controllers\ReviewController): hanya untuk booking lunas yang tanggal check-out-nya sudah lewat
 * (Booking::isReviewable), satu ulasan per booking, dan ulasan menunggu moderasi staf di panel admin sebelum tampil di
 * situs dan aplikasi. Bedanya hanya jalan masuknya: token member pemilik booking, bukan tautan bertanda tangan.
 */
final class ReviewController
{
    public function store(ReviewRequest $request, string $code): JsonResponse
    {
        $member = $request->member();
        $booking = $member->bookings()->where('code', $code)->with('review')->first()
            ?? throw new ApiError(ErrorCode::NotFound);

        // Situs menampilkan "ulasan sudah kami terima" dan tidak membuka formulirnya lagi.
        if ($booking->review !== null) {
            throw new ApiError(ErrorCode::ReviewAlreadySubmitted);
        }

        if (! $booking->isReviewable()) {
            throw new ApiError(ErrorCode::ReviewNotAllowed);
        }

        try {
            $review = Review::query()->create([
                'booking_id' => $booking->id,
                'member_id' => $booking->member_id,
                'hotel_id' => $booking->hotel_id,
                'rating' => $request->rating(),
                'comment' => $request->comment(),
                'status' => ReviewStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            // Satu ulasan per booking (indeks unik, seperti situs): kiriman yang bersamaan, misalnya tombol yang ditekan
            // dua kali, tidak mengubah ulasan pertama.
            throw new ApiError(ErrorCode::ReviewAlreadySubmitted);
        }

        // Dibaca ulang supaya kolom yang diisi bawaan database (balasan, waktu tampil) ikut ada.
        $review->refresh()->setRelation('booking', $booking)->setRelation('member', $member);

        return ApiResponse::ok(ContentResource::myReview($review), status: 201);
    }
}
