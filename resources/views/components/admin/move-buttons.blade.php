@props(['action', 'label', 'first' => false, 'last' => false])

{{-- Tombol naik dan turun untuk urutan tampil (App\Support\SortOrder). Baris paling atas tidak bisa naik, baris paling
     bawah tidak bisa turun. --}}
<div class="flex gap-1">
    @foreach (['up' => ['▲', 'Naikkan', $first], 'down' => ['▼', 'Turunkan', $last]] as $direction => [$icon, $verb, $disabled])
        <form method="POST" action="{{ $action }}">
            @csrf
            <input type="hidden" name="direction" value="{{ $direction }}">
            <button type="submit" @disabled($disabled)
                    class="rounded-md border border-slate-300 bg-white px-2 py-1 text-xs text-slate-700 hover:bg-slate-50 disabled:cursor-not-allowed disabled:opacity-40">
                <span aria-hidden="true">{{ $icon }}</span><span class="sr-only">{{ $verb }} {{ $label }}</span>
            </button>
        </form>
    @endforeach
</div>
