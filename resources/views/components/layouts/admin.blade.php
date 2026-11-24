@props(['title' => 'Panel Admin'])

@php
    // Menu panel admin; modul hanya tampil bagi staf yang punya haknya.
    $navItems = array_values(array_filter([
        ['label' => 'Dashboard', 'url' => route('admin.dashboard'), 'active' => request()->routeIs('admin.dashboard')],
        $adminStaff->can('bookings.manage')
            ? ['label' => 'Booking', 'url' => route('admin.bookings.index'), 'active' => request()->routeIs('admin.bookings.*')]
            : null,
        $adminStaff->can('members.manage')
            ? ['label' => 'Member', 'url' => route('admin.members.index'), 'active' => request()->routeIs('admin.members.*')]
            : null,
        $adminStaff->can('promo-codes.manage')
            ? ['label' => 'Kode promo', 'url' => route('admin.promo-codes.index'), 'active' => request()->routeIs('admin.promo-codes.*')]
            : null,
        $adminStaff->can('loyalty-tiers.manage')
            ? ['label' => 'Diskon tamu berulang', 'url' => route('admin.loyalty-tiers.index'), 'active' => request()->routeIs('admin.loyalty-tiers.*')]
            : null,
        $adminStaff->can('reviews.manage')
            ? ['label' => 'Ulasan', 'url' => route('admin.reviews.index'), 'active' => request()->routeIs('admin.reviews.*')]
            : null,
        $adminStaff->can('rooms.manage')
            ? ['label' => 'Kamar', 'url' => route('admin.rooms.index'), 'active' => request()->routeIs('admin.rooms.*', 'admin.room-types.*')]
            : null,
        $adminStaff->can('rooms.manage')
            ? ['label' => 'Harga & jatah', 'url' => route('admin.rates.index'), 'active' => request()->routeIs('admin.rates.*')]
            : null,
        $adminStaff->can('hotels.manage')
            ? ['label' => 'Konten beranda', 'url' => route('admin.home-content.edit'), 'active' => request()->routeIs('admin.home-content.*', 'admin.sliders.*')]
            : null,
        $adminStaff->can('facilities.manage')
            ? ['label' => 'Fasilitas', 'url' => route('admin.facilities.index'), 'active' => request()->routeIs('admin.facilities.*')]
            : null,
        $adminStaff->can('packages.manage')
            ? ['label' => 'Paket', 'url' => route('admin.packages.index'), 'active' => request()->routeIs('admin.packages.*')]
            : null,
        $adminStaff->can('promos.manage')
            ? ['label' => 'Promo', 'url' => route('admin.promos.index'), 'active' => request()->routeIs('admin.promos.*')]
            : null,
        $adminStaff->can('gallery.manage')
            ? ['label' => 'Galeri', 'url' => route('admin.gallery.index'), 'active' => request()->routeIs('admin.gallery.*')]
            : null,
        $adminStaff->can('events.manage')
            ? ['label' => 'Event', 'url' => route('admin.events.index'), 'active' => request()->routeIs('admin.events.*')]
            : null,
        $adminStaff->can('hotel-settings.manage')
            ? ['label' => 'Hotel', 'url' => route('admin.hotels.index'), 'active' => request()->routeIs('admin.hotels.*')]
            : null,
        $adminStaff->can('payment-settings.manage')
            ? ['label' => 'Pembayaran', 'url' => route('admin.payment-settings.index'), 'active' => request()->routeIs('admin.payment-settings.*')]
            : null,
        $adminStaff->can('access.manage')
            ? ['label' => 'Staf', 'url' => route('admin.staff.index'), 'active' => request()->routeIs('admin.staff.*')]
            : null,
        $adminStaff->can('access.manage')
            ? ['label' => 'Posisi', 'url' => route('admin.positions.index'), 'active' => request()->routeIs('admin.positions.*')]
            : null,
        $adminStaff->can('activity-log.view')
            ? ['label' => 'Log aktivitas', 'url' => route('admin.activity-log.index'), 'active' => request()->routeIs('admin.activity-log.*')]
            : null,
    ]));
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} — Panel Admin</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <div class="flex min-h-screen">
        <aside class="hidden w-60 shrink-0 flex-col bg-slate-900 text-slate-200 md:flex">
            <div class="px-5 py-5 text-base font-semibold text-white">Panel Admin</div>

            <nav aria-label="Menu admin" class="flex-1 space-y-1 px-3 text-sm">
                @foreach ($navItems as $item)
                    <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                       @class([
                           'block rounded-md px-3 py-2',
                           'bg-slate-800 text-white' => $item['active'],
                           'hover:bg-slate-800' => ! $item['active'],
                       ])>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-white px-6 py-3">
                <form method="POST" action="{{ route('admin.active-hotel.update') }}" class="flex items-center gap-2 text-sm">
                    @csrf
                    @method('PUT')
                    <label for="active-hotel" class="text-slate-500">Hotel</label>

                    @if ($adminHotels->isEmpty())
                        <span class="font-medium text-amber-700">Belum ada hotel yang ditugaskan</span>
                    @else
                        <select id="active-hotel" name="hotel_id" onchange="this.form.submit()"
                                class="rounded-md border border-slate-300 bg-white px-2 py-1.5 font-medium">
                            @foreach ($adminHotels as $hotel)
                                <option value="{{ $hotel->id }}" @selected($adminActiveHotel?->is($hotel))>{{ $hotel->name }}{{ $hotel->is_active ? '' : ' (nonaktif)' }}</option>
                            @endforeach
                        </select>
                        <noscript><button type="submit" class="rounded-md border border-slate-300 px-2 py-1.5">Ganti</button></noscript>
                    @endif
                </form>

                <div class="flex items-center gap-4 text-sm">
                    <span class="text-slate-600">{{ $adminStaff->fullName() }}</span>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 hover:bg-slate-50">Keluar</button>
                    </form>
                </div>
            </header>

            {{-- Di layar kecil menu samping disembunyikan; menunya pindah ke baris ini. --}}
            <nav aria-label="Menu admin" class="flex gap-1 overflow-x-auto border-b border-slate-200 bg-white px-4 py-2 text-sm md:hidden">
                @foreach ($navItems as $item)
                    <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                       @class([
                           'shrink-0 rounded-md px-3 py-1.5',
                           'bg-slate-900 text-white' => $item['active'],
                           'text-slate-700 hover:bg-slate-100' => ! $item['active'],
                       ])>
                        {{ $item['label'] }}
                    </a>
                @endforeach
            </nav>

            <main class="flex-1 p-4 sm:p-6">
                <h1 class="text-xl font-semibold">{{ $title }}</h1>

                @if ($adminActiveHotel !== null && ! $adminActiveHotel->is_active)
                    {{-- Hanya super admin yang bisa membuka hotel nonaktif, misalnya hotel baru yang masih disiapkan. --}}
                    <p role="status" class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                        {{ $adminActiveHotel->name }} nonaktif: situsnya belum bisa dibuka tamu. Aktifkan di menu Hotel setelah siap.
                    </p>
                @endif

                <x-admin.flash class="mt-4" />

                <div class="mt-5">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>
</body>
</html>
