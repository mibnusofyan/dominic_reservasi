@props([
    'images', 'upload', 'moveRoute', 'deleteRoute', 'params', 'label',
    'max' => \App\Support\Gallery::MAX_IMAGES,
    'cover' => true,
    'note' => 'Gambar pertama menjadi sampul di situs.',
])

@php
    use App\Support\Gallery;

    $bag = $errors->getBag('images');
    $messages = collect($bag->messages())->filter(fn ($list, $key) => str_starts_with($key, 'images'))->flatten()->unique();
    $spaceLeft = max(0, $max - $images->count());
    $types = implode(',', array_map(fn (string $mime): string => 'image/'.$mime, Gallery::MIMES));
@endphp

{{-- Gambar sebuah model di panel admin (App\Support\Gallery): daftar menurut urutan tampil, bila perlu dengan sampul di
     depan, tombol naik dan turun, hapus dengan konfirmasi, dan unggah beberapa berkas sekaligus. --}}
<div {{ $attributes }}>
    @if ($images->isEmpty())
        <p>Belum ada gambar. {{ $note }}</p>
    @else
        <p>{{ $note }} Ubah urutannya dengan tombol naik dan turun.</p>
        <ol class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
            @foreach ($images as $image)
                @php
                    $name = 'gambar '.$loop->iteration.' '.$label;
                    $source = $image->hasGeneratedConversion('thumb') ? $image->getUrl('thumb') : $image->getUrl();
                @endphp
                <li class="rounded-lg border border-slate-200 bg-white p-2">
                    <div class="relative">
                        <img src="{{ $source }}" alt="{{ ucfirst($name) }}" loading="lazy" class="aspect-[4/3] w-full rounded-md object-cover">
                        @if ($cover && $loop->first)
                            <x-admin.badge tone="green" class="absolute top-1 left-1">Sampul</x-admin.badge>
                        @endif
                    </div>
                    <div class="mt-2 flex items-center justify-between gap-2">
                        <x-admin.move-buttons :action="route($moveRoute, $params + ['image' => $image->id])" :label="$name"
                                              :first="$loop->first" :last="$loop->last" />
                        <details class="text-right">
                            <summary class="cursor-pointer text-xs text-red-700">Hapus<span class="sr-only"> {{ $name }}</span></summary>
                            <form method="POST" action="{{ route($deleteRoute, $params + ['image' => $image->id]) }}" class="mt-1">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="admin-btn-danger px-2 py-1 text-xs">Ya, hapus</button>
                            </form>
                        </details>
                    </div>
                </li>
            @endforeach
        </ol>
    @endif

    @if ($spaceLeft > 0)
        <form method="POST" action="{{ $upload }}" enctype="multipart/form-data" class="mt-4 space-y-2">
            @csrf
            <label for="images" class="block text-sm font-semibold text-ink">Tambah gambar</label>
            <input id="images" name="images[]" type="file" multiple accept="{{ $types }}" required
                   aria-describedby="images-hint{{ $messages->isNotEmpty() ? ' images-error' : '' }}"
                   class="block w-full text-sm text-slate-700 file:mr-3 file:cursor-pointer file:rounded-lg file:border-0 file:bg-slate-900 file:px-3.5 file:py-2 file:text-sm file:font-semibold file:text-white">
            <p id="images-hint" class="text-xs text-slate-500">
                JPEG, PNG, atau WebP, paling besar {{ Gallery::MAX_KILOBYTES / 1024 }} MB dan {{ Gallery::MAX_SIDE }} × {{ Gallery::MAX_SIDE }} piksel
                per gambar. Masih bisa ditambah {{ $spaceLeft }} gambar (paling banyak {{ $max }}).
            </p>
            @if ($messages->isNotEmpty())
                <div id="images-error" class="space-y-1">
                    @foreach ($messages as $message)
                        <p class="text-sm text-red-700">{{ $message }}</p>
                    @endforeach
                </div>
            @endif
            <button type="submit" class="admin-btn">Unggah</button>
        </form>
    @else
        <p class="mt-4 text-sm text-slate-600">Sudah ada {{ $max }} gambar, batas paling banyak. Hapus gambar lama dulu sebelum menambah.</p>
    @endif
</div>
