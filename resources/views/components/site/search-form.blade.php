@props(['action' => null, 'stay' => null, 'checkIn' => null, 'stacked' => false, 'prefix' => 'search', 'submit' => null, 'secondary' => false])

@php
    use App\Domain\Inventory\SearchOrder;
    use App\Support\StaySearch;

    $today = today()->toDateString();
    $selected = ($stay?->checkIn ?? $checkIn)?->toDateString() ?? $today;
    $values = [
        'nights' => $stay?->nights ?? 1,
        'guests' => $stay?->guests ?? StaySearch::DEFAULT_GUESTS,
        'rooms' => $stay?->rooms ?? 1,
    ];
    $limits = [
        'nights' => (int) config('booking.max_nights'),
        'guests' => (int) config('booking.max_guests'),
        'rooms' => (int) config('booking.max_rooms'),
    ];
    // Urutan hasil yang sedang dipilih ikut dibawa saat pencarian diubah.
    $order = SearchOrder::fromQuery(request()->query('sort'));

    // Dua bentuk: bilah cari berbentuk pil (bawaan) atau kotak pemesanan bergaris di kartu harga detail kamar.
    $style = $stacked
        ? ['form' => 'space-y-4', 'fields' => 'booking-fields', 'cell' => 'booking-cell', 'label' => 'booking-label', 'input' => 'booking-input']
        : ['form' => 'search-bar', 'fields' => 'search-fields', 'cell' => 'search-segment', 'label' => 'search-label', 'input' => 'search-input'];
@endphp

{{--
    Formulir cari kamar: ke daftar kamar situs hotel (bawaan), ke pencarian semua hotel, atau ke detail kamar.
    Hasilnya menampilkan ketersediaan dan harga untuk seluruh masa menginap.
--}}
<form method="GET" action="{{ $action ?? route('rooms.index') }}" {{ $attributes->class([$style['form']]) }}>
    <div class="{{ $style['fields'] }}">
        <div @class([$style['cell'], 'lg:flex-[1.35]' => ! $stacked])>
            <label for="{{ $prefix }}-check-in" class="{{ $style['label'] }}">{{ __('site.search.check_in') }}</label>
            <input id="{{ $prefix }}-check-in" name="check_in" type="date" value="{{ $selected }}" min="{{ $today }}" required data-picker class="{{ $style['input'] }}">
        </div>

        @foreach (['nights', 'guests', 'rooms'] as $name)
            <div class="{{ $style['cell'] }}">
                <label for="{{ $prefix }}-{{ $name }}" class="{{ $style['label'] }}">{{ __('site.search.'.$name) }}</label>
                <select id="{{ $prefix }}-{{ $name }}" name="{{ $name }}" class="{{ $style['input'] }}">
                    @foreach (range(1, $limits[$name]) as $number)
                        <option value="{{ $number }}" @selected($values[$name] === $number)>{{ $number }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
    </div>

    @if ($order !== SearchOrder::Recommended)
        <input type="hidden" name="sort" value="{{ $order->value }}">
    @endif

    @if ($stacked)
        {{-- Di kartu harga yang sudah punya tombol pesan, tombol cek ulang menjadi tombol kedua bergaris. --}}
        <button type="submit" @class(['btn-lg btn-block', 'btn-brand' => ! $secondary, 'btn-outline' => $secondary])>
            {{ $submit ?? __('site.search.submit') }}
        </button>
    @else
        <div class="mt-2 lg:mt-0 lg:pl-2">
            <button type="submit" class="btn-brand btn-block h-12 lg:inline-flex lg:w-12 lg:px-0 xl:w-auto xl:px-5">
                <x-site.icon name="search" class="size-4.5" :stroke="2.75" />
                <span class="lg:sr-only xl:not-sr-only">{{ $submit ?? __('site.search.submit') }}</span>
            </button>
        </div>
    @endif
</form>
