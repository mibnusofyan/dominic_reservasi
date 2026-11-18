{{-- Fasilitas, paket, atau promo hotel aktif (matriks fitur E-16), menurut urutan tampil di situs. --}}
<x-layouts.admin :title="$labels['plural']">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-600">Urutan di sini sama dengan urutan {{ $labels['singular'] }} di situs hotel.</p>
        <a href="{{ route('admin.'.$route.'.create') }}" class="admin-btn">Tambah {{ $labels['singular'] }}</a>
    </div>

    @if ($items->isEmpty())
        <x-admin.empty class="mt-4">Belum ada {{ $labels['singular'] }} di hotel ini.</x-admin.empty>
    @else
        <ol class="mt-4 divide-y divide-slate-100 rounded-lg border border-slate-200 bg-white">
            @foreach ($items as $item)
                @php
                    $image = $item->getFirstMedia('image');
                @endphp
                <li class="flex flex-wrap items-center gap-3 px-4 py-3">
                    <x-admin.move-buttons :action="route('admin.'.$route.'.move', ['item' => $item->id])" :label="$item->name"
                                          :first="$loop->first" :last="$loop->last" />
                    @if ($image !== null)
                        <img src="{{ $image->hasGeneratedConversion('thumb') ? $image->getUrl('thumb') : $image->getUrl() }}" alt=""
                             class="h-14 w-20 rounded object-cover">
                    @else
                        <span class="flex h-14 w-20 items-center justify-center rounded bg-slate-100 text-center text-xs text-slate-500">Tanpa gambar</span>
                    @endif
                    <div class="min-w-48 flex-1">
                        <a href="{{ route('admin.'.$route.'.edit', ['item' => $item->id]) }}" class="admin-link">{{ $item->name }}</a>
                        @if ($item->description)
                            <div class="text-xs text-slate-500">{{ \Illuminate\Support\Str::limit($item->description, 120) }}</div>
                        @endif
                    </div>
                </li>
            @endforeach
        </ol>
    @endif
</x-layouts.admin>
