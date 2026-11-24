@props(['entries', 'title' => 'Riwayat perubahan', 'empty' => 'Belum ada perubahan yang tercatat.', 'withLabel' => false])

{{-- Jejak perubahan dari activity_log (App\Support\ChangeLog, juga jejak hotel dan staf): catatan terbaru lebih dulu,
     masing-masing dengan daftar perubahannya, waktu, dan pelakunya. withLabel menyebut data yang diubah, untuk halaman yang
     memuat catatan beberapa data sekaligus. --}}
<x-admin.card :title="$title" :class="$attributes->get('class')">
    @if ($entries->isEmpty())
        <p>{{ $empty }}</p>
    @else
        <ul class="divide-y divide-slate-100">
            @foreach ($entries as $entry)
                @php
                    $changes = $entry->getProperty('changes');
                    $label = $withLabel ? $entry->getProperty('label') : null;
                @endphp
                <li class="py-2 first:pt-0">
                    <div class="text-slate-900">{{ $entry->description }}{{ is_string($label) ? ': '.$label : '' }}</div>
                    @if (is_array($changes) && $changes !== [])
                        <ul class="mt-1 list-disc pl-5 text-slate-700">
                            @foreach ($changes as $change)
                                <li class="break-words">{{ $change }}</li>
                            @endforeach
                        </ul>
                    @endif
                    <div class="mt-0.5 text-xs text-slate-500">
                        {{ $entry->created_at?->translatedFormat('j F Y, H:i') }}
                        · {{ $entry->causer instanceof \App\Domain\Staff\Staff ? $entry->causer->fullName() : 'Staf' }}
                    </div>
                </li>
            @endforeach
        </ul>
    @endif
</x-admin.card>
