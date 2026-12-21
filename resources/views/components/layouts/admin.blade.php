@props(['title' => 'Panel Admin'])

@php
    // Menu panel admin, dikelompokkan seperti menu tuan rumah Airbnb; modul hanya tampil bagi staf yang punya haknya.
    // Modul yang juga ada di menu situs publik memakai ikon yang sama di sana (Kamar, Fasilitas, Paket, Promo, Event)
    // dan di menu member (Booking).
    $navItems = array_values(array_filter([
        ['group' => null, 'label' => 'Dashboard', 'icon' => 'dashboard', 'url' => route('admin.dashboard'), 'active' => request()->routeIs('admin.dashboard')],
        $adminStaff->can('bookings.manage')
            ? ['group' => 'Reservasi', 'label' => 'Booking', 'icon' => 'receipt', 'url' => route('admin.bookings.index'), 'active' => request()->routeIs('admin.bookings.*')]
            : null,
        $adminStaff->can('members.manage')
            ? ['group' => 'Reservasi', 'label' => 'Member', 'icon' => 'users', 'url' => route('admin.members.index'), 'active' => request()->routeIs('admin.members.*')]
            : null,
        $adminStaff->can('promo-codes.manage')
            ? ['group' => 'Reservasi', 'label' => 'Kode promo', 'icon' => 'ticket', 'url' => route('admin.promo-codes.index'), 'active' => request()->routeIs('admin.promo-codes.*')]
            : null,
        $adminStaff->can('loyalty-tiers.manage')
            ? ['group' => 'Reservasi', 'label' => 'Diskon tamu berulang', 'icon' => 'award', 'url' => route('admin.loyalty-tiers.index'), 'active' => request()->routeIs('admin.loyalty-tiers.*')]
            : null,
        $adminStaff->can('reviews.manage')
            ? ['group' => 'Reservasi', 'label' => 'Ulasan', 'icon' => 'star-outline', 'url' => route('admin.reviews.index'), 'active' => request()->routeIs('admin.reviews.*')]
            : null,
        $adminStaff->can('rooms.manage')
            ? ['group' => 'Kamar & harga', 'label' => 'Kamar', 'icon' => 'bed', 'url' => route('admin.rooms.index'), 'active' => request()->routeIs('admin.rooms.*', 'admin.room-types.*')]
            : null,
        $adminStaff->can('rooms.manage')
            ? ['group' => 'Kamar & harga', 'label' => 'Harga & jatah', 'icon' => 'banknote', 'url' => route('admin.rates.index'), 'active' => request()->routeIs('admin.rates.*')]
            : null,
        $adminStaff->can('hotels.manage')
            ? ['group' => 'Konten situs', 'label' => 'Konten beranda', 'icon' => 'home', 'url' => route('admin.home-content.edit'), 'active' => request()->routeIs('admin.home-content.*', 'admin.sliders.*')]
            : null,
        $adminStaff->can('facilities.manage')
            ? ['group' => 'Konten situs', 'label' => 'Fasilitas', 'icon' => 'sparkles', 'url' => route('admin.facilities.index'), 'active' => request()->routeIs('admin.facilities.*')]
            : null,
        $adminStaff->can('packages.manage')
            ? ['group' => 'Konten situs', 'label' => 'Paket', 'icon' => 'gift', 'url' => route('admin.packages.index'), 'active' => request()->routeIs('admin.packages.*')]
            : null,
        $adminStaff->can('promos.manage')
            ? ['group' => 'Konten situs', 'label' => 'Promo', 'icon' => 'tag', 'url' => route('admin.promos.index'), 'active' => request()->routeIs('admin.promos.*')]
            : null,
        $adminStaff->can('gallery.manage')
            ? ['group' => 'Konten situs', 'label' => 'Galeri', 'icon' => 'photo', 'url' => route('admin.gallery.index'), 'active' => request()->routeIs('admin.gallery.*')]
            : null,
        $adminStaff->can('events.manage')
            ? ['group' => 'Konten situs', 'label' => 'Event', 'icon' => 'calendar', 'url' => route('admin.events.index'), 'active' => request()->routeIs('admin.events.*')]
            : null,
        $adminStaff->can('hotel-settings.manage')
            ? ['group' => 'Pengaturan', 'label' => 'Hotel', 'icon' => 'building', 'url' => route('admin.hotels.index'), 'active' => request()->routeIs('admin.hotels.*')]
            : null,
        $adminStaff->can('payment-settings.manage')
            ? ['group' => 'Pengaturan', 'label' => 'Pembayaran', 'icon' => 'card', 'url' => route('admin.payment-settings.index'), 'active' => request()->routeIs('admin.payment-settings.*')]
            : null,
        $adminStaff->can('access.manage')
            ? ['group' => 'Pengaturan', 'label' => 'Staf', 'icon' => 'id-badge', 'url' => route('admin.staff.index'), 'active' => request()->routeIs('admin.staff.*')]
            : null,
        $adminStaff->can('access.manage')
            ? ['group' => 'Pengaturan', 'label' => 'Posisi', 'icon' => 'shield', 'url' => route('admin.positions.index'), 'active' => request()->routeIs('admin.positions.*')]
            : null,
        $adminStaff->can('activity-log.view')
            ? ['group' => 'Pengaturan', 'label' => 'Log aktivitas', 'icon' => 'history', 'url' => route('admin.activity-log.index'), 'active' => request()->routeIs('admin.activity-log.*')]
            : null,
    ]));
    $navGroups = collect($navItems)->groupBy(fn (array $item): string => $item['group'] ?? '');
    $staffInitial = mb_strtoupper(mb_substr($adminStaff->fullName(), 0, 1));

    // Tanda di atas menu: logo hotel yang sedang dikelola. Hotel tanpa logo memakai huruf awal namanya, dan staf yang
    // belum punya hotel melihat huruf awal nama grup.
    $hotelLogo = $adminActiveHotel?->imageUrl(\App\Domain\Hotel\Hotel::LOGO, 'thumb');
    $hotelInitial = mb_strtoupper(mb_substr($adminActiveHotel?->name ?? (string) config('app.name'), 0, 1));
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} — Panel Admin</title>
    <link rel="icon" type="image/png" sizes="192x192" href="/favicon-group.png">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-soft text-ink antialiased">
    <div class="flex min-h-screen">
        {{-- Menu samping terang dengan garis tipis, seperti panel tuan rumah Airbnb. Tautannya teks saja (test membaca labelnya). --}}
        <aside class="sticky top-0 hidden h-screen w-64 shrink-0 flex-col border-r border-line-soft bg-white md:flex">
            <div class="flex h-18 shrink-0 items-center gap-3 px-6">
                @if ($hotelLogo !== null)
                    <img src="{{ $hotelLogo }}" alt="" class="h-10 w-auto max-w-22 shrink-0 object-contain">
                @else
                    <span class="flex size-9 shrink-0 items-center justify-center rounded-[0.625rem] bg-linear-to-br from-[#1766ff] via-brand-500 to-[#0846d4] text-[0.9375rem] font-extrabold text-white shadow-badge" aria-hidden="true">{{ $hotelInitial }}</span>
                @endif
                <div class="min-w-0 leading-tight">
                    <p class="text-[0.9375rem] font-bold tracking-tight text-ink">Panel Admin</p>
                    <p class="truncate text-xs text-muted">{{ config('app.name') }}</p>
                </div>
            </div>

            <nav aria-label="Menu admin" class="flex-1 overflow-y-auto px-3 pt-2 pb-8 text-sm [scrollbar-color:var(--color-line)_transparent] [scrollbar-width:thin]">
                @foreach ($navGroups as $group => $items)
                    <div @class(['mt-6' => ! $loop->first])>
                        @if ($group !== '')
                            <p class="px-3 pb-1.5 text-xs font-semibold text-muted">{{ $group }}</p>
                        @endif
                        <ul class="space-y-0.5">
                            @foreach ($items as $item)
                                {{-- Ikon di luar tautan karena tautan menu berisi teks saja (test membaca labelnya). Ikon
                                     menumpang di ruang kiri tautan dan tidak menangkap klik, jadi seluruh baris tetap tautan. --}}
                                <li class="group relative">
                                    <x-site.icon :name="$item['icon']" @class([
                                        'pointer-events-none absolute top-1/2 left-3 size-4.5 -translate-y-1/2 transition-colors duration-200',
                                        'text-brand-600' => $item['active'],
                                        'text-muted group-focus-within:text-ink group-hover:text-ink' => ! $item['active'],
                                    ]) />
                                    <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                                       @class([
                                           'block rounded-lg py-2 pr-3 pl-10 transition-colors duration-200',
                                           'bg-mist font-semibold text-ink' => $item['active'],
                                           'text-ink-soft hover:bg-soft hover:text-ink' => ! $item['active'],
                                       ])>
                                        {{ $item['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-30 flex min-h-18 items-center justify-between gap-3 border-b border-line-soft bg-white/95 px-4 py-3 backdrop-blur sm:gap-4 sm:px-6 lg:px-8">
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    @if ($hotelLogo !== null)
                        <img src="{{ $hotelLogo }}" alt="" class="h-9 w-auto max-w-16 shrink-0 object-contain md:hidden">
                    @else
                        <span class="flex size-9 shrink-0 items-center justify-center rounded-[0.625rem] bg-linear-to-br from-[#1766ff] via-brand-500 to-[#0846d4] text-[0.9375rem] font-extrabold text-white shadow-badge md:hidden" aria-hidden="true">{{ $hotelInitial }}</span>
                    @endif

                    <form method="POST" action="{{ route('admin.active-hotel.update') }}" class="flex min-w-0 flex-1 items-center gap-2.5 text-sm sm:flex-none">
                        @csrf
                        @method('PUT')
                        <label for="active-hotel" class="sr-only text-muted sm:not-sr-only">Hotel</label>

                        @if ($adminHotels->isEmpty())
                            <span class="font-semibold text-warning">Belum ada hotel yang ditugaskan</span>
                        @else
                            {{-- Pemilih hotel berbentuk pil seperti tombol pencarian Airbnb. --}}
                            <select id="active-hotel" name="hotel_id" data-submit-on-change
                                    class="select-chevron h-10 w-full min-w-0 rounded-full border border-line bg-white pl-4 text-sm font-semibold text-ink shadow-pill transition-shadow duration-200 hover:shadow-card sm:w-auto sm:max-w-xs">
                                @foreach ($adminHotels as $hotel)
                                    <option value="{{ $hotel->id }}" @selected($adminActiveHotel?->is($hotel))>{{ $hotel->name }}{{ $hotel->is_active ? '' : ' (nonaktif)' }}</option>
                                @endforeach
                            </select>
                            <noscript><button type="submit" class="admin-btn-secondary">Ganti</button></noscript>
                        @endif
                    </form>
                </div>

                <div class="flex shrink-0 items-center gap-1 text-sm sm:gap-2">
                    <span class="flex items-center gap-2.5 pr-1">
                        <span class="flex size-8 shrink-0 items-center justify-center rounded-full bg-ink text-xs font-semibold text-white" aria-hidden="true">{{ $staffInitial }}</span>
                        <span class="hidden font-medium text-ink-soft sm:inline">{{ $adminStaff->fullName() }}</span>
                    </span>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button type="submit" class="inline-flex cursor-pointer items-center gap-2 rounded-lg p-2.5 font-semibold text-ink-soft transition-colors duration-200 hover:bg-soft hover:text-ink sm:px-3 sm:py-2">
                            <x-site.icon name="logout" class="size-4" :stroke="2" />
                            <span class="sr-only sm:not-sr-only">Keluar</span>
                        </button>
                    </form>
                </div>
            </header>

            {{-- Di layar kecil menu samping disembunyikan; menunya pindah ke baris cip yang bisa digeser ini. --}}
            <nav aria-label="Menu admin" class="border-b border-line-soft bg-white md:hidden">
                <ul class="scrollbar-none flex gap-2 overflow-x-auto px-4 py-3 text-sm">
                    @foreach ($navItems as $item)
                        <li class="shrink-0">
                            <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                               @class([
                                   'block rounded-full border px-4 py-2 font-medium transition-colors duration-200',
                                   'border-ink bg-ink text-white' => $item['active'],
                                   'border-line text-ink-soft hover:border-ink hover:text-ink' => ! $item['active'],
                               ])>
                                {{ $item['label'] }}
                            </a>
                        </li>
                    @endforeach
                </ul>
            </nav>

            <main class="mx-auto w-full max-w-[90rem] flex-1 px-4 py-6 sm:px-6 sm:py-8 lg:px-8">
                <h1 class="text-2xl leading-tight font-bold tracking-tight text-ink sm:text-[1.75rem]">{{ $title }}</h1>

                @if ($adminActiveHotel !== null && ! $adminActiveHotel->is_active)
                    {{-- Hanya super admin yang bisa membuka hotel nonaktif, misalnya hotel baru yang masih disiapkan. --}}
                    <p role="status" class="mt-4 flex items-start gap-3 rounded-lg border border-warning/25 bg-warning-soft px-4 py-3 text-sm text-ink">
                        <x-site.icon name="alert" class="mt-0.5 size-4 shrink-0 text-warning" :stroke="2" />
                        <span>{{ $adminActiveHotel->name }} nonaktif: situsnya belum bisa dibuka tamu. Aktifkan di menu Hotel setelah siap.</span>
                    </p>
                @endif

                <x-admin.flash class="mt-4" />

                <div class="mt-6">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>
</body>
</html>
