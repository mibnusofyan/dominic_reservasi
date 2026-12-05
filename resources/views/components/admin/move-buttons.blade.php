@props(['action', 'label', 'first' => false, 'last' => false])

{{-- Tombol naik dan turun untuk urutan tampil (App\Support\SortOrder). Baris paling atas tidak bisa naik, baris paling
     bawah tidak bisa turun. --}}
<div class="flex gap-1">
    @foreach (['up' => ['▲', 'Naikkan', $first], 'down' => ['▼', 'Turunkan', $last]] as $direction => [$icon, $verb, $disabled])
        <form method="POST" action="{{ $action }}">
            @csrf
            <input type="hidden" name="direction" value="{{ $direction }}">
            <button type="submit" @disabled($disabled)
                    class="flex size-8 cursor-pointer items-center justify-center rounded-lg border border-slate-300 bg-white text-[0.625rem] text-ink-soft transition-colors duration-200 hover:border-ink hover:text-ink disabled:cursor-not-allowed disabled:opacity-40 disabled:hover:border-slate-300">
                <span aria-hidden="true">{{ $icon }}</span><span class="sr-only">{{ $verb }} {{ $label }}</span>
            </button>
        </form>
    @endforeach
</div>
