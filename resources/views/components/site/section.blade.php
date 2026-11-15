@props(['title', 'tone' => 'white', 'id' => null])

{{-- Satu bagian halaman dengan judul di tengah, seperti situs lama: putih dan abu terang berselang-seling. --}}
<section @if ($id) id="{{ $id }}" @endif
    {{ $attributes->class(['py-16', 'bg-white' => $tone === 'white', 'bg-stone-100' => $tone === 'grey']) }}>
    <div class="mx-auto max-w-6xl px-4">
        <h2 class="section-title text-center">{{ $title }}</h2>

        <div class="mt-10">
            {{ $slot }}
        </div>
    </div>
</section>
