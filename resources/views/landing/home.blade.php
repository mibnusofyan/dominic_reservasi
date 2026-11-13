<x-layouts.site>
    <h1 class="text-3xl font-semibold">{{ config('app.name') }}</h1>

    <ul class="mt-6 grid gap-4 sm:grid-cols-2">
        @foreach ($hotels as $hotel)
            <li class="rounded-lg border border-stone-200 bg-white p-5">
                @if ($url = $hotelUrl($hotel))
                    <a href="{{ $url }}" class="font-medium hover:underline">{{ $hotel->name }}</a>
                @else
                    <span class="font-medium">{{ $hotel->name }}</span>
                @endif
            </li>
        @endforeach
    </ul>
</x-layouts.site>
