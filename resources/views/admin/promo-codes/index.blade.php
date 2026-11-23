@php
    use App\Domain\Promotion\PromoCodeState;
    use App\Http\Admin\StatusBadge;
    use App\Support\Money;

    $today = today();
@endphp

{{-- Kode promo hotel aktif dan kode untuk semua hotel (matriks fitur E-17). --}}
<x-layouts.admin title="Kode promo">
    <div class="flex flex-wrap items-start justify-between gap-3">
        <p class="max-w-2xl text-sm text-slate-600">
            Kode yang dimasukkan tamu saat checkout untuk mendapat potongan. Kode promo tidak digabung dengan diskon tamu berulang;
            yang potongannya lebih besar yang dipakai.
            @unless ($canManageAll)
                Kode untuk semua hotel hanya bisa diubah super admin.
            @endunless
        </p>
        <a href="{{ route('admin.promo-codes.create') }}" class="admin-btn">Tambah kode promo</a>
    </div>

    @if ($codes->isEmpty())
        <x-admin.empty class="mt-4">Belum ada kode promo untuk hotel ini.</x-admin.empty>
    @else
        <x-admin.table caption="Kode promo" class="mt-4">
            <x-slot:head>
                <tr>
                    <th scope="col" class="px-3 py-3">Kode</th>
                    <th scope="col" class="px-3 py-3">Potongan</th>
                    <th scope="col" class="px-3 py-3">Berlaku di</th>
                    <th scope="col" class="px-3 py-3">Masa berlaku</th>
                    <th scope="col" class="px-3 py-3 text-right">Pemakaian</th>
                    <th scope="col" class="px-3 py-3">Status</th>
                </tr>
            </x-slot:head>

            @foreach ($codes as $code)
                @php([$label, $tone] = StatusBadge::promoCode(PromoCodeState::of($code, (int) $code->uses_count, $today)))
                <tr class="hover:bg-slate-50">
                    <td class="min-w-40 px-3 py-3">
                        <a href="{{ route('admin.promo-codes.edit', ['promoCode' => $code->id]) }}" class="admin-link font-mono font-medium">{{ $code->code }}</a>
                        @if ($code->description !== null)
                            <div class="text-xs text-slate-500">{{ $code->description }}</div>
                        @endif
                    </td>
                    <td class="px-3 py-3">
                        {{ $code->discountLabel() }}
                        @if ($code->min_spend !== null)
                            <div class="text-xs text-slate-500">Minimal transaksi {{ Money::rupiah($code->min_spend) }}</div>
                        @endif
                    </td>
                    <td class="px-3 py-3 whitespace-nowrap">{{ $code->hotel_id === null ? 'Semua hotel' : 'Hotel ini' }}</td>
                    <td class="px-3 py-3 whitespace-nowrap">{{ $code->starts_on->translatedFormat('j M Y') }} – {{ $code->ends_on->translatedFormat('j M Y') }}</td>
                    <td class="px-3 py-3 text-right whitespace-nowrap">
                        {{ number_format((int) $code->uses_count, 0, ',', '.') }}{{ $code->quota !== null ? ' / '.number_format($code->quota, 0, ',', '.') : '' }}
                    </td>
                    <td class="px-3 py-3"><x-admin.badge :tone="$tone">{{ $label }}</x-admin.badge></td>
                </tr>
            @endforeach
        </x-admin.table>
    @endif
</x-layouts.admin>
