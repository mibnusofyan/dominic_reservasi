<?php

declare(strict_types=1);

use App\Domain\Payment\PaymentMethod;

it('memberi nama yang mudah dibaca untuk kode metode bayar, dalam dua bahasa', function (string $code, string $id, string $en): void {
    expect(PaymentMethod::label($code, 'id'))->toBe($id)
        ->and(PaymentMethod::label($code, 'en'))->toBe($en);
})->with([
    'QRIS lewat Doku' => ['QRIS_DOKU', 'QRIS (Doku)', 'QRIS (Doku)'],
    'virtual account' => ['VIRTUAL_ACCOUNT_BCA', 'Virtual Account BCA', 'BCA Virtual Account'],
    'gerai' => ['ONLINE_TO_OFFLINE_INDOMARET', 'Indomaret', 'Indomaret'],
    'kartu kredit' => ['CREDIT_CARD', 'Kartu kredit', 'Credit card'],
    'kode sistem lama' => ['cstore', 'Gerai ritel', 'Convenience store'],
    'pembayaran tiruan' => ['fake', 'Pembayaran tiruan', 'Simulated payment'],
]);

it('menampilkan kode yang belum dikenal apa adanya', function (): void {
    expect(PaymentMethod::label('KANAL_BARU_DOKU', 'id'))->toBe('KANAL_BARU_DOKU')
        ->and(PaymentMethod::label('kanal.baru', 'en'))->toBe('kanal.baru')
        ->and(PaymentMethod::label('QRIS.', 'id'))->toBe('QRIS.')
        ->and(PaymentMethod::label(null))->toBeNull()
        ->and(PaymentMethod::label('  '))->toBeNull();
});

it('memakai bahasa yang sedang dipakai bila bahasanya tidak disebut', function (): void {
    expect(PaymentMethod::label('VIRTUAL_ACCOUNT_BNI'))->toBe('Virtual Account BNI');

    app()->setLocale('en');

    expect(PaymentMethod::label('VIRTUAL_ACCOUNT_BNI'))->toBe('BNI Virtual Account');
});

it('punya nama untuk kode yang sama dalam bahasa Indonesia dan Inggris', function (): void {
    $id = trans('payment.methods', [], 'id');
    $en = trans('payment.methods', [], 'en');

    expect($id)->toBeArray()->not->toBeEmpty()
        ->and(array_keys((array) $en))->toBe(array_keys((array) $id));
});
