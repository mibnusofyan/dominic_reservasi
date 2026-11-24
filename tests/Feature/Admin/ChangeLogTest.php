<?php

declare(strict_types=1);

use App\Domain\Hotel\Hotel;
use App\Domain\Staff\Staff;
use App\Support\ChangeLog;
use Spatie\Activitylog\Models\Activity;

it('menulis perubahan yang bisa dibaca dari dua potret nilai', function (): void {
    $labels = [
        'name' => 'Nama',
        'note' => 'Catatan',
        'active' => static fn (string|bool|null $on): string => $on === true ? 'Diaktifkan' : 'Dinonaktifkan',
        'pool' => 'Kolam renang',
        'same' => 'Sama',
    ];

    expect(ChangeLog::changes(
        ['name' => 'Lama', 'note' => null, 'active' => true, 'same' => 'x'],
        ['name' => 'Baru', 'note' => 'Isi', 'active' => false, 'same' => 'x'],
        $labels,
    ))->toBe(['Nama: Lama → Baru', 'Catatan: — → Isi', 'Dinonaktifkan'])
        ->and(ChangeLog::changes(['note' => 'Isi'], ['note' => ''], $labels))->toBe(['Catatan: Isi → —'])
        ->and(ChangeLog::changes(['active' => false], ['active' => true], $labels))->toBe(['Diaktifkan'])
        ->and(ChangeLog::changes(['pool' => false], ['pool' => true], $labels))->toBe(['Kolam renang: tidak → ya'])
        ->and(ChangeLog::changes(['name' => 'Sama'], ['name' => 'Sama'], $labels))->toBe([]);
});

it('mencatat pelaku yang diberikan beserta nama, hotel, dan perubahannya', function (): void {
    $hotel = Hotel::factory()->create();
    $other = Hotel::factory()->create();
    $actor = Staff::factory()->create();
    // Staf lain yang sedang masuk tidak boleh tercatat sebagai pelaku.
    $this->actingAs(Staff::factory()->superAdmin()->create(), 'staff');
    $log = app(ChangeLog::class);

    $log->record('uji', $hotel, $actor, 'updated', 'Data diubah', 'Nama data', ['Angka: 1 → 2'], $hotel->id);
    $log->record('uji', $other, $actor, 'created', 'Data lain ditambahkan', 'Data lain');
    $log->record('uji', $hotel, $actor, 'deleted', 'Data dihapus', 'Nama data');
    activity('lain')->performedOn($hotel)->log('Catatan log lain');

    $entries = Activity::query()->inLog('uji')->orderBy('id')->get();
    expect($entries[0]->only(['event', 'description', 'causer_id', 'subject_id']))
        ->toBe(['event' => 'updated', 'description' => 'Data diubah', 'causer_id' => $actor->id, 'subject_id' => $hotel->id])
        ->and($entries[0]->properties->all())->toBe(['label' => 'Nama data', 'hotel_id' => $hotel->id, 'changes' => ['Angka: 1 → 2']])
        ->and($entries[2]->properties->all())->toBe(['label' => 'Nama data'])
        // Catatan satu data: tanpa data lain dan tanpa log lain.
        ->and($log->of('uji', $hotel)->pluck('description')->all())->toBe(['Data dihapus', 'Data diubah'])
        // Catatan satu log: semua datanya, terbaru lebih dulu, sebanyak batasnya.
        ->and($log->latest('uji', 2)->pluck('description')->all())->toBe(['Data dihapus', 'Data lain ditambahkan'])
        ->and($log->latest('uji')->first()?->causer?->is($actor))->toBeTrue();
});
