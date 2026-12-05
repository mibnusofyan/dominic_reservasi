@props(['results', 'stay', 'order', 'urls', 'showHotel' => false])

@php
    use App\Domain\Inventory\SearchOrder;

    $available = $results->filter->isAvailable()->count();
@endphp

{{-- Ringkasan, pilihan urutan berbentuk pil, dan kisi kartu hasil pencarian kamar, seperti hasil pencarian Airbnb. --}}
<div class="flex flex-wrap items-end justify-between gap-4 border-b border-line-soft pb-6">
    <div>
        <p class="text-base font-semibold text-ink">
            {{ __('site.search.summary', [
                'check_in' => $stay->checkIn->translatedFormat('j F Y'),
                'check_out' => $stay->checkOut()->translatedFormat('j F Y'),
                'nights' => trans_choice('site.search.nights_count', $stay->nights, ['count' => $stay->nights]),
                'guests' => trans_choice('site.search.guests_count', $stay->guests, ['count' => $stay->guests]),
                'rooms' => trans_choice('site.search.rooms_count', $stay->rooms, ['count' => $stay->rooms]),
            ]) }}
        </p>
        <p role="status" class="mt-1 text-sm text-muted">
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
        <nav aria-label="{{ __('site.search.sort') }}" class="flex flex-wrap items-center gap-2 text-sm">
            <span class="mr-1 inline-flex items-center gap-1.5 text-muted"><x-site.icon name="sort" class="size-4" />{{ __('site.search.sort') }}:</span>
            @foreach (SearchOrder::cases() as $option)
                <a href="{{ request()->fullUrlWithQuery(['sort' => $option === SearchOrder::Recommended ? null : $option->value]) }}"
                   @if ($option === $order) aria-current="true" @endif class="chip">
                    {{ __('site.search.order.'.$option->value) }}
                </a>
            @endforeach
        </nav>
    @endif
</div>

@if ($results->isNotEmpty())
    <ul class="mt-8 grid gap-x-6 gap-y-10 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4">
        @foreach ($results as $result)
            <li>
                <x-site.room-result :result="$result" :url="$urls[$result->room->id]"
                                    :hotel-name="$showHotel ? $result->room->hotel->name : null" />
            </li>
        @endforeach
    </ul>
@endif

<p class="mt-10 flex items-center gap-2 text-sm text-muted">
    <x-site.icon name="info" class="size-4" />
    {{ __('site.search.recheck') }}
</p>
