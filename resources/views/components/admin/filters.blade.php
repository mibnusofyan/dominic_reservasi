@props(['action', 'active' => false])

{{-- Formulir filter daftar admin: GET biasa, jadi filter ikut di alamat halaman dan bisa dibagikan atau dibuka lagi. --}}
<form method="GET" action="{{ $action }}" role="search" {{ $attributes->class('rounded-lg border border-slate-200 bg-white p-4 sm:p-5') }}>
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        {{ $slot }}
    </div>
    <div class="mt-5 flex flex-wrap items-center gap-2">
        <button type="submit" class="admin-btn">
            <x-site.icon name="search" class="size-4" :stroke="2" />
            Terapkan
        </button>
        @if ($active)
            <a href="{{ $action }}" class="admin-btn-secondary">Hapus filter</a>
        @endif
    </div>
</form>
