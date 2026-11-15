@props(['event'])

{{-- Tanggal acara: satu tanggal, atau rentang bila tanggal selesai berbeda. --}}
@if ($event->starts_on)
    <p {{ $attributes->class(['text-sm text-stone-500']) }}>
        <time datetime="{{ $event->starts_on->toDateString() }}">{{ $event->starts_on->translatedFormat('j F Y') }}</time>
        @if ($event->ends_on && ! $event->ends_on->isSameDay($event->starts_on))
            –
            <time datetime="{{ $event->ends_on->toDateString() }}">{{ $event->ends_on->translatedFormat('j F Y') }}</time>
        @endif
    </p>
@endif
