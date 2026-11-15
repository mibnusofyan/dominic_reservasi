@props(['checkIn' => null])

@php
    $today = today()->toDateString();
    $selected = $checkIn?->toDateString() ?? $today;
@endphp

{{--
    Formulir cari kamar. Saat ini mengantar ke daftar kamar dengan harga tanggal yang dipilih;
    pemeriksaan ketersediaan dan pemesanan ditambahkan bersama alur reservasi.
--}}
<form method="GET" action="{{ route('rooms.index') }}"
      {{ $attributes->class(['grid gap-4 rounded-sm bg-white p-5 shadow-lg sm:grid-cols-2 lg:grid-cols-5 lg:items-end']) }}>
    <div>
        <label for="search-check-in" class="block text-sm font-bold text-stone-700">{{ __('site.search.check_in') }}</label>
        <input id="search-check-in" name="check_in" type="date" value="{{ $selected }}" min="{{ $today }}" required
               class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
    </div>

    <div>
        <label for="search-nights" class="block text-sm font-bold text-stone-700">{{ __('site.search.nights') }}</label>
        <select id="search-nights" name="nights" class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
            @foreach (range(1, config('booking.max_nights')) as $nights)
                <option value="{{ $nights }}" @selected((int) request('nights', 1) === $nights)>{{ $nights }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="search-guests" class="block text-sm font-bold text-stone-700">{{ __('site.search.guests') }}</label>
        <select id="search-guests" name="guests" class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
            @foreach (range(1, config('booking.max_guests')) as $guests)
                <option value="{{ $guests }}" @selected((int) request('guests', 2) === $guests)>{{ $guests }}</option>
            @endforeach
        </select>
    </div>

    <div>
        <label for="search-rooms" class="block text-sm font-bold text-stone-700">{{ __('site.search.rooms') }}</label>
        <select id="search-rooms" name="rooms" class="mt-1 w-full rounded-sm border border-stone-300 bg-stone-50 px-3 py-2 text-sm">
            @foreach (range(1, config('booking.max_rooms')) as $rooms)
                <option value="{{ $rooms }}" @selected((int) request('rooms', 1) === $rooms)>{{ $rooms }}</option>
            @endforeach
        </select>
    </div>

    <button type="submit" class="btn-brand h-10 sm:col-span-2 lg:col-span-1">{{ __('site.search.submit') }}</button>
</form>
