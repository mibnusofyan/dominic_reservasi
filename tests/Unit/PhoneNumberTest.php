<?php

declare(strict_types=1);

use App\Support\PhoneNumber;

it('mengubah nomor dari data lama ke format internasional', function (?string $number, ?string $expected): void {
    expect(PhoneNumber::international($number))->toBe($expected);
})->with([
    'telepon kantor' => ['(0281) 6574888', '622816574888'],
    'ponsel berawalan 0' => ['0858 5877 8888', '6285858778888'],
    'sudah berkode negara' => ['6285782239999', '6285782239999'],
    'dengan tanda plus' => ['+62 857-8223-9999', '6285782239999'],
    'tanpa angka' => ['-', null],
    'kosong' => [null, null],
]);

it('membuat alamat tautan telepon dan WhatsApp', function (): void {
    expect(PhoneNumber::telUri('(0281) 6574888'))->toBe('tel:+622816574888')
        ->and(PhoneNumber::whatsappUrl('0858 5877 8888'))->toBe('https://wa.me/6285858778888')
        ->and(PhoneNumber::telUri(''))->toBeNull()
        ->and(PhoneNumber::whatsappUrl(null))->toBeNull();
});
