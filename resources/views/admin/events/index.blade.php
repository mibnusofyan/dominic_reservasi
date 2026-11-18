@php
    use App\Domain\Staff\Staff;
@endphp

{{-- Event dan berita hotel aktif (matriks fitur E-16), dengan urutan yang sama dengan halaman event di situs. --}}
<x-layouts.admin title="Event">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">Tanggal mulai terbaru lebih dulu; event tanpa tanggal di akhir, seperti di situs hotel.</p>
        <a href="{{ route('admin.events.create') }}" class="admin-btn">Tambah event</a>
    </div>

    @if ($events->isEmpty())
        <x-admin.empty class="mt-4">Belum ada event di hotel ini.</x-admin.empty>
    @else
        <ol class="mt-4 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
            @foreach ($events as $event)
                @php
                    $image = $event->getFirstMedia('image');
                    $dates = match (true) {
                        $event->starts_on === null => 'Tanpa tanggal',
                        $event->ends_on === null || $event->ends_on->equalTo($event->starts_on) => $event->starts_on->translatedFormat('j M Y'),
                        default => $event->starts_on->translatedFormat('j M Y').' – '.$event->ends_on->translatedFormat('j M Y'),
                    };
                @endphp
                <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                    @if ($image !== null)
                        <img src="{{ $image->hasGeneratedConversion('thumb') ? $image->getUrl('thumb') : $image->getUrl() }}" alt=""
                             class="h-14 w-20 rounded object-cover">
                    @else
                        <span class="flex h-14 w-20 items-center justify-center rounded bg-slate-100 text-center text-xs text-slate-500">Tanpa gambar</span>
                    @endif
                    <div class="min-w-48 flex-1">
                        <a href="{{ route('admin.events.edit', ['event' => $event->id]) }}" class="admin-link">{{ $event->title }}</a>
                        <div class="text-xs text-slate-500">
                            {{ $dates }}
                            @if ($event->creator instanceof Staff)
                                · Dibuat oleh {{ $event->creator->fullName() }}
                            @endif
                        </div>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</x-layouts.admin>
