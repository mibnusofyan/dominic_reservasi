@php
    use App\Http\Admin\Controllers\LoyaltyTierController;

    $createErrors = $errors->getBag('create');
    $fromCreate = old('form') === 'create';
@endphp

{{-- Aturan diskon tamu berulang untuk seluruh grup (matriks fitur B-12, E-17; MATRIKS-FITUR.md A.7), hanya untuk super admin. --}}
<x-layouts.admin title="Diskon tamu berulang">
    <p class="max-w-3xl text-sm text-slate-600">
        Member otomatis mendapat potongan setelah sejumlah menginap lunas yang tanggal check-out-nya sudah lewat, di semua hotel dan
        termasuk booking lama. Tingkat tertinggi yang tercapai yang berlaku, dan potongannya dihitung dari subtotal kamar dan extrabed.
        Diskon ini tidak digabung dengan kode promo; yang potongannya lebih besar yang dipakai. Aturan ini berlaku untuk seluruh grup,
        jadi hanya super admin yang bisa mengubahnya.
    </p>

    @unless ($tiers->contains('is_active', true))
        <p role="status" class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Belum ada tingkat yang aktif, jadi tamu belum mendapat diskon tamu berulang.
        </p>
    @endunless

    @foreach ($tiers as $tier)
        @php
            $bag = $errors->getBag('tier-'.$tier->id);
            $mine = old('form') === 'tier-'.$tier->id;
            $value = fn (string $field): mixed => $mine ? old($field) : $tier->{$field};
            $id = fn (string $field): string => 'tier-'.$tier->id.'-'.$field;
            $describedBy = fn (string $field, bool $hint = false): string => trim(($hint ? $id($field).'-hint ' : '').($bag->has($field) ? $id($field).'-error' : ''));
        @endphp
        <x-admin.card :title="'Setelah '.$tier->min_paid_stays.' kali menginap'" :id="'tingkat-'.$tier->id" class="mt-4">
            <p class="text-slate-600">
                {{ number_format($reached[$tier->id] ?? 0, 0, ',', '.') }} member sudah mencapai tingkat ini.
                @unless ($tier->is_active)
                    <x-admin.badge class="ml-1">Nonaktif</x-admin.badge>
                @endunless
            </p>

            <form method="POST" action="{{ route('admin.loyalty-tiers.update', ['tier' => $tier->id]) }}" class="mt-4 space-y-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="form" value="tier-{{ $tier->id }}">
                <div class="grid gap-4 sm:grid-cols-3">
                    @foreach (['min_paid_stays' => 'Setelah menginap (kali)', 'discount_percent' => 'Potongan (persen)', 'max_discount' => 'Batas potongan (rupiah)'] as $field => $label)
                        <div>
                            <label for="{{ $id($field) }}" class="block text-sm font-medium text-slate-800">{{ $label }}</label>
                            <input id="{{ $id($field) }}" name="{{ $field }}" type="text" inputmode="numeric" class="admin-input mt-1"
                                   value="{{ $value($field) }}" @if ($field !== 'max_discount') required @endif
                                   @if ($describedBy($field, $field === 'max_discount') !== '') aria-describedby="{{ $describedBy($field, $field === 'max_discount') }}" @endif
                                   @if ($bag->has($field)) aria-invalid="true" @endif>
                            @if ($field === 'max_discount')
                                <p id="{{ $id($field) }}-hint" class="mt-1 text-xs text-slate-500">Kosongkan bila tanpa batas.</p>
                            @endif
                            @if ($bag->has($field))
                                <p id="{{ $id($field) }}-error" class="mt-1 text-sm text-red-700">{{ $bag->first($field) }}</p>
                            @endif
                        </div>
                    @endforeach
                </div>
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" @checked($mine ? (bool) old('is_active') : $tier->is_active)>
                    Aktif
                </label>
                <button type="submit" class="admin-btn-secondary">Simpan tingkat</button>
            </form>

            <details class="mt-4">
                <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus tingkat ini</summary>
                <form method="POST" action="{{ route('admin.loyalty-tiers.destroy', ['tier' => $tier->id]) }}" class="mt-2">
                    @csrf
                    @method('DELETE')
                    <p class="text-slate-600">Potongan yang sudah tercatat di booking tidak berubah.</p>
                    <button type="submit" class="admin-btn-danger mt-2">Ya, hapus tingkat {{ $tier->min_paid_stays }} kali menginap</button>
                </form>
            </details>
        </x-admin.card>
    @endforeach

    <x-admin.card title="Tambah tingkat" class="mt-4">
        <form id="tier-create" method="POST" action="{{ route('admin.loyalty-tiers.store') }}" class="space-y-4">
            @csrf
            <input type="hidden" name="form" value="create">
            <div class="grid gap-4 sm:grid-cols-3">
                @foreach (['min_paid_stays' => 'Setelah menginap (kali)', 'discount_percent' => 'Potongan (persen)', 'max_discount' => 'Batas potongan (rupiah)'] as $field => $label)
                    <div>
                        <label for="new-{{ $field }}" class="block text-sm font-medium text-slate-800">{{ $label }}</label>
                        <input id="new-{{ $field }}" name="{{ $field }}" type="text" inputmode="numeric" class="admin-input mt-1"
                               value="{{ $fromCreate ? old($field) : '' }}" @if ($field !== 'max_discount') required @endif
                               @if ($createErrors->has($field)) aria-invalid="true" aria-describedby="new-{{ $field }}-error" @endif>
                        @if ($createErrors->has($field))
                            <p id="new-{{ $field }}-error" class="mt-1 text-sm text-red-700">{{ $createErrors->first($field) }}</p>
                        @endif
                    </div>
                @endforeach
            </div>
            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="is_active" value="1" @checked($fromCreate && old('is_active'))>
                Aktif
            </label>
            <p class="text-xs text-slate-500">
                Jumlah menginap 1 sampai {{ number_format(LoyaltyTierController::MAX_STAYS, 0, ',', '.') }}, dan potongan 1 sampai
                {{ LoyaltyTierController::MAX_PERCENT }} persen. Batas potongan tidak wajib.
            </p>
            <button type="submit" class="admin-btn">Tambah tingkat</button>
        </form>
    </x-admin.card>

    <x-admin.history :entries="$history" class="mt-4" with-label />
</x-layouts.admin>
