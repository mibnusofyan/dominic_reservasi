<?php

declare(strict_types=1);

namespace App\Domain\Promotion;

use App\Domain\Booking\Booking;
use App\Domain\Booking\BookingStatus;
use App\Domain\Member\Member;
use Illuminate\Database\Eloquent\Builder;

/**
 * Potongan harga booking (keputusan K-05; RANCANGAN-SKEMA.md §3.8; MATRIKS-FITUR.md Lampiran A):
 * kode promo yang dimasukkan tamu, atau diskon tamu berulang yang berlaku otomatis. Keduanya tidak digabung; yang
 * potongannya lebih besar yang dipakai.
 *
 * Potongan dihitung dari subtotal sebelum potongan (kamar + extrabed). Seperti stok, kuota kode promo tidak disimpan
 * sebagai angka yang dinaikkan dan diturunkan, tetapi dihitung dari booking yang masih menunggu atau lunas.
 */
final class Discounts
{
    /**
     * @param  int  $base  subtotal sebelum potongan
     * @param  bool  $lock  kunci baris kode promo; hanya di dalam transaksi booking, setelah tarif kamar dan extrabed
     *                      dikunci, supaya dua checkout serentak tidak sama-sama memakai kuota terakhir
     */
    public function promo(mixed $input, int $hotelId, ?Member $member, int $base, bool $lock = false): PromoCheck
    {
        $code = PromoCode::normalize($input);

        if ($code === null) {
            return PromoCheck::none();
        }

        $query = PromoCode::query()->where('code', $code);
        $promo = ($lock ? $query->lockForUpdate() : $query)->first();

        // Kode yang dinonaktifkan dijawab sama dengan kode yang tidak ada.
        if ($promo === null || ! $promo->is_active) {
            return new PromoCheck($code, null, 'not_found', 0);
        }

        $amount = $this->promoAmount($promo, $base);
        $today = today();

        $problem = match (true) {
            $promo->hotel_id !== null && $promo->hotel_id !== $hotelId => 'wrong_hotel',
            $today->lt($promo->starts_on) => 'not_started',
            $today->gt($promo->ends_on) => 'ended',
            $promo->min_spend !== null && $base < $promo->min_spend => 'min_spend',
            // Potongan tidak boleh menghabiskan seluruh subtotal (K-15).
            $amount >= $base => 'too_large',
            $promo->quota !== null && $this->uses($promo) >= $promo->quota => 'quota_reached',
            $member !== null && $this->uses($promo, $member) >= $promo->per_member_limit => 'already_used',
            default => null,
        };

        return new PromoCheck($code, $promo, $problem, $problem === null ? $amount : 0);
    }

    /**
     * Diskon tamu berulang dari jumlah menginap lunas yang tanggal check-out-nya sudah lewat, di semua hotel dan
     * termasuk booking lama hasil impor. Tingkat tertinggi yang tercapai yang berlaku.
     *
     * @param  int  $base  subtotal sebelum potongan
     */
    public function loyalty(?Member $member, int $base): LoyaltyCheck
    {
        if ($member === null || $base === 0) {
            return LoyaltyCheck::none();
        }

        $stays = self::paidStays()->where('member_id', $member->id)->count();

        $tier = LoyaltyTier::query()
            ->where('is_active', true)
            ->where('min_paid_stays', '<=', $stays)
            ->orderByDesc('min_paid_stays')
            ->first();

        if ($tier === null) {
            return new LoyaltyCheck($stays, null, 0);
        }

        $amount = intdiv($base * $tier->discount_percent, 100);

        return new LoyaltyCheck($stays, $tier, $tier->max_discount === null ? $amount : min($amount, $tier->max_discount));
    }

    /**
     * Menginap yang dihitung untuk diskon tamu berulang: booking lunas yang tanggal check-out-nya sudah lewat (sebelum hari
     * ini), di semua hotel.
     *
     * @return Builder<Booking>
     */
    public static function paidStays(): Builder
    {
        return Booking::query()
            ->where('status', BookingStatus::Paid)
            ->where('check_out_date', '<', today()->toDateString());
    }

    /**
     * Potongan yang dipakai: yang lebih besar di antara kode promo dan diskon tamu berulang. Bila sama besar, diskon
     * tamu berulang yang dipakai, supaya kuota kode promo tidak terpakai.
     */
    public static function choose(PromoCheck $promo, LoyaltyCheck $loyalty): ?AppliedDiscount
    {
        $promoAmount = $promo->isValid() ? $promo->amount : 0;

        if ($promoAmount > $loyalty->amount) {
            return AppliedDiscount::fromPromo($promo);
        }

        return $loyalty->tier !== null && $loyalty->amount > 0 ? AppliedDiscount::fromLoyalty($loyalty, $loyalty->tier) : null;
    }

    private function promoAmount(PromoCode $promo, int $base): int
    {
        if ($promo->discount_type === PromoDiscountType::Fixed) {
            return $promo->discount_value;
        }

        $amount = intdiv($base * $promo->discount_value, 100);

        return $promo->max_discount === null ? $amount : min($amount, $promo->max_discount);
    }

    /**
     * Pemakaian kode oleh booking yang masih menunggu atau lunas, oleh semua member atau oleh satu member.
     */
    private function uses(PromoCode $promo, ?Member $member = null): int
    {
        return $promo->holdingUses()
            ->when($member !== null, fn (Builder $query) => $query->whereHas('booking', fn (Builder $booking) => $booking->where('member_id', $member?->id)))
            ->count();
    }
}
