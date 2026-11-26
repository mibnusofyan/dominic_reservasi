<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Payment\Payment;
use App\Domain\Payment\PaymentLog;
use App\Domain\Payment\PaymentLogType;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;

/*
 * Masa simpan payment_logs (config/payment.php): catatan yang lebih tua dari dua belas bulan dihapus setiap malam,
 * tagihannya sendiri tetap disimpan.
 */

beforeEach(function (): void {
    $this->freezeSecond();
    $this->payment = pendingDokuPayment(roomFor(Hotel::factory()->create()));
});

function paymentLogAt(CarbonImmutable $at, ?Payment $payment): PaymentLog
{
    $log = new PaymentLog(['payment_id' => $payment?->id, 'type' => PaymentLogType::Notification, 'request' => ['order' => ['invoice_number' => 'DM-UJI']]]);
    $log->created_at = $at;
    $log->updated_at = $at;
    $log->save();

    return $log;
}

it('menghapus catatan yang lebih tua dari dua belas bulan, termasuk yang tanpa tagihan', function (): void {
    $now = CarbonImmutable::now();
    paymentLogAt($now->subMonths(12)->subSecond(), $this->payment);
    paymentLogAt($now->subMonths(13), null);
    $edge = paymentLogAt($now->subMonths(12), $this->payment);
    $recent = paymentLogAt($now->subMonths(11), $this->payment);

    $this->artisan('model:prune', ['--model' => [PaymentLog::class]])->assertSuccessful();

    expect(PaymentLog::query()->orderBy('id')->pluck('id')->all())->toBe([$edge->id, $recent->id])
        ->and(Payment::query()->whereKey($this->payment->id)->exists())->toBeTrue();
});

it('mengikuti masa simpan di config', function (): void {
    config(['payment.log_retention_months' => 6]);
    $now = CarbonImmutable::now();
    paymentLogAt($now->subMonths(7), $this->payment);
    $newer = paymentLogAt($now->subMonths(5), $this->payment);

    $this->artisan('model:prune', ['--model' => [PaymentLog::class]])->assertSuccessful();

    expect(PaymentLog::query()->pluck('id')->all())->toBe([$newer->id]);
});

it('menyimpan catatan dua belas bulan dan membersihkannya setiap malam', function (): void {
    expect(config('payment.log_retention_months'))->toBe(12);

    $event = collect(app(Schedule::class)->events())->sole(fn ($event): bool => str_contains((string) $event->command, 'model:prune'));
    expect($event->expression)->toBe('0 3 * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and((string) $event->command)->toContain('--model=')->toContain('PaymentLog');
});
