@props(['results', 'stay', 'order', 'urls', 'showHotel' => false])

@php
    use App\Domain\Inventory\SearchOrder;

    $available = $results->filter->isAvailable()->count();
@endphp

{{-- Ringkasan, pilihan urutan, dan kartu hasil pencarian kamar. --}}
<div class="flex flex-wrap items-baseline justify-between gap-4">
    <div>
        <p class="font-bold text-stone-800">
            {{ __('site.search.summary', [
                'check_in' => $stay->checkIn->translatedFormat('j F Y'),
                'check_out' => $stay->checkOut()->translatedFormat('j F Y'),
                'nights' => trans_choice('site.search.nights_count', $stay->nights, ['count' => $stay->nights]),
                'guests' => trans_choice('site.search.guests_count', $stay->guests, ['count' => $stay->guests]),
                'rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]),
            ]) }}
        </p>
        <p role="status" class="mt-1 text-sm text-stone-600">
            @if ($results->isEmpty())
                {{ __('site.search.no_rooms') }}
            @elseif ($available === 0)
                {{ __('site.search.none_available') }}
            @else
                {{ trans_choice('site.search.available_count', $available, ['count' => $available]) }}
            @endif
        </p>
    </div>

    @if ($available > 1)
        <nav aria-label="{{ __('site.search.sort') }}" class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm">
            <span class="text-stone-500">{{ __('site.search.sort') }}:</span>
            @foreach (SearchOrder::cases() as $option)
                <a href="{{ request()->fullUrlWithQuery(['sort' => $option === SearchOrder::Recommended ? null : $option->value]) }}"
                   @if ($option === $order) aria-current="true" @endif
                   @class(['font-bold text-brand-600' => $option === $order, 'text-stone-700 hover:text-brand-600' => $option !== $order])>
                    {{ __('site.search.order.'.$option->value) }}
                </a>
            @endforeach
        </nav>
    @endif
</div>

@if ($results->isNotEmpty())
    <ul class="mt-8 grid gap-6 sm:grid-cols-2 lg:grid-cols-3">
        @foreach ($results as $result)
            <li>
                <x-site.room-result :result="$result" :url="$urls[$result->room->id]"
                                    :hotel-name="$showHotel ? $result->room->hotel->name : null" />
            </li>
        @endforeach
    </ul>
@endif

<p class="mt-8 text-xs text-stone-500">{{ __('site.search.recheck') }}</p>
