@props(['title' => null, 'description' => null, 'image' => null, 'bottomBar' => false])

@php
    $siteName = $siteHotel?->name ?? config('app.name');
    $logo = $siteHotel?->imageUrl('logo', 'thumb');
    $otherHotels = $siteHotels->reject(fn ($hotel) => $hotel->is($siteHotel));
    /** @var \App\Domain\Member\Member|null $member */
    $member = auth('member')->user();
    // Tombol WhatsApp memakai nomor ponsel hotel, seperti situs lama. Nomor WhatsApp petugas bersifat internal.
    $whatsapp = \App\Support\PhoneNumber::whatsappUrl($siteHotel?->mobile_phone);
    // Telepon kantor dan ponsel yang sama cukup ditulis sekali.
    $phones = collect([$siteHotel?->phone, $siteHotel?->mobile_phone])
        ->filter(fn ($phone) => \App\Support\PhoneNumber::international($phone) !== null)
        ->unique(fn ($phone) => \App\Support\PhoneNumber::international($phone));

    // Urutan mengikuti situs lama: Beranda, Kamar, Fasilitas, Paket, Promo, Acara. Hotel lain dalam grup ada di sisi
    // kanan kepala halaman, di tempat tombol "Become a host" pada Airbnb.
    $menu = [['label' => __('site.nav.home'), 'icon' => 'home', 'url' => route('home'), 'active' => request()->routeIs('home')]];

    $hotelLinks = $otherHotels->filter(fn ($other) => $other->url() !== null)
        ->map(fn ($other) => [
            'label' => $other->name,
            'url' => $other->url(),
            'logo' => $other->imageUrl(\App\Domain\Hotel\Hotel::LOGO, 'thumb'),
        ])->values()->all();

    if ($siteHotel) {
        $menu[] = ['label' => __('site.nav.rooms'), 'icon' => 'bed', 'url' => route('rooms.index'), 'active' => request()->routeIs('rooms.*')];

        $facilityLinks = $siteGalleryCategories->map(fn ($category) => [
            'label' => $category->name,
            'url' => route('gallery.show', $category->urlKey()),
            'active' => request()->routeIs('gallery.show') && request()->route('category') === $category->urlKey(),
        ])->all();

        $menu[] = $facilityLinks === []
            ? ['label' => __('site.nav.facilities'), 'icon' => 'sparkles', 'url' => route('facilities.index'), 'active' => request()->routeIs('facilities.*', 'gallery.*')]
            : ['label' => __('site.nav.facilities'), 'icon' => 'sparkles', 'active' => request()->routeIs('facilities.*', 'gallery.*'), 'children' => array_merge(
                [['label' => __('site.nav.all_facilities'), 'url' => route('facilities.index'), 'active' => request()->routeIs('facilities.*')]],
                $facilityLinks,
            )];

        foreach (['packages' => ['gift', $siteHasPackages], 'promos' => ['tag', $siteHasPromos], 'events' => ['calendar', $siteHasEvents]] as $section => [$icon, $visible]) {
            if ($visible) {
                $menu[] = ['label' => __('site.nav.'.$section), 'icon' => $icon, 'url' => route($section.'.index'), 'active' => request()->routeIs($section.'.*')];
            }
        }
    }

    $initial = $member ? mb_strtoupper(mb_substr($member->displayName(), 0, 1)) : null;
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#ffffff">
    <title>{{ $title ? $title.' — '.$siteName : $siteName }}</title>
    @php
        $metaDescription = $description ?: $siteDescription;
        $metaImage = $image ?: $siteImage;
        $canonical = \App\Support\Seo::canonicalUrl();
    @endphp
    <meta name="description" content="{{ $metaDescription }}">
    <link rel="canonical" href="{{ $canonical }}">
    <link rel="icon" type="{{ $siteFavicon['type'] }}"@if ($siteFavicon['sizes']) sizes="{{ $siteFavicon['sizes'] }}"@endif href="{{ $siteFavicon['url'] }}">
    <link rel="apple-touch-icon" href="{{ $siteFavicon['url'] }}">
    @unless ($siteIndexable)
        <meta name="robots" content="noindex, nofollow">
    @endunless

    {{-- Pratinjau saat tautan dibagikan di media sosial dan aplikasi pesan. --}}
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="{{ $siteName }}">
    <meta property="og:title" content="{{ $title ?? $siteName }}">
    <meta property="og:description" content="{{ $metaDescription }}">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:locale" content="{{ app()->getLocale() === 'en' ? 'en_US' : 'id_ID' }}">
    @if ($metaImage)
        <meta property="og:image" content="{{ $metaImage }}">
    @endif
    <meta name="twitter:card" content="{{ $metaImage ? 'summary_large_image' : 'summary' }}">
    @stack('head')
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
{{-- Halaman dengan bilah pemesanan tetap di bawah layar kecil (bottomBar) memberi ruang agar kaki halaman tidak tertutup. --}}
<body @class(['flex min-h-screen flex-col bg-white font-sans text-ink antialiased', 'pb-20 lg:pb-0' => $bottomBar])>
    <a href="#isi" class="sr-only focus:not-sr-only focus:fixed focus:top-3 focus:left-3 focus:z-[60] focus:rounded-full focus:bg-white focus:px-5 focus:py-3 focus:text-sm focus:font-semibold focus:shadow-float">
        {{ __('site.skip') }}
    </a>

    <header class="sticky top-0 z-40 border-b border-line-soft bg-white">
        <div class="container-page flex h-20 items-center justify-between gap-6">
            <a href="{{ route('home') }}" class="flex shrink-0 items-center gap-3 rounded-lg">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $siteName }}" class="h-10 w-auto sm:h-11">
                @else
                    <span class="text-xl font-extrabold tracking-[-0.03em] text-brand-500">{{ $siteName }}</span>
                @endif
            </a>

            {{-- Tab menu layar lebar: ikon dan label dengan garis bawah, seperti tab kategori Airbnb. --}}
            <nav aria-label="{{ __('site.nav.menu') }}" class="hidden items-center gap-6 lg:flex xl:gap-8">
                @foreach ($menu as $item)
                    @if ($item['children'] ?? null)
                        <details class="group relative" data-dropdown>
                            <summary class="tab cursor-pointer list-none" @if ($item['active']) data-active @endif>
                                <x-site.icon :name="$item['icon']" class="hidden size-5 xl:block" />
                                {{ $item['label'] }}
                                <x-site.icon name="chevron-down" class="size-3.5 transition-transform duration-200 group-open:rotate-180" :stroke="2.25" />
                            </summary>
                            <ul class="menu-panel right-auto left-0 max-h-[70vh] w-64 overflow-y-auto">
                                @foreach ($item['children'] as $child)
                                    <li>
                                        <a href="{{ $child['url'] }}" class="menu-item" @if ($child['active'] ?? false) aria-current="page" @endif>
                                            {{ $child['label'] }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @else
                        <a href="{{ $item['url'] }}" class="tab" @if ($item['active']) aria-current="page" @endif>
                            <x-site.icon :name="$item['icon']" class="hidden size-5 xl:block" />
                            {{ $item['label'] }}
                        </a>
                    @endif
                @endforeach
            </nav>

            <div class="flex shrink-0 items-center justify-end gap-1">
                @if ($hotelLinks !== [])
                    <details class="group relative hidden lg:block" data-dropdown>
                        <summary class="flex cursor-pointer list-none items-center gap-1.5 rounded-full px-4 py-2.5 text-sm font-semibold text-ink transition-colors duration-200 hover:bg-mist">
                            {{ __('site.nav.hotels') }}
                            <x-site.icon name="chevron-down" class="size-3.5 transition-transform duration-200 group-open:rotate-180" :stroke="2.25" />
                        </summary>
                        <ul class="menu-panel max-h-[70vh] w-72 overflow-y-auto">
                            @foreach ($hotelLinks as $link)
                                <li>
                                    <a href="{{ $link['url'] }}" class="menu-item">
                                        <x-site.hotel-logo :src="$link['logo']" />
                                        {{ $link['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </details>
                @endif

                <details class="group relative hidden lg:block" data-dropdown>
                    <summary class="btn-icon list-none" title="{{ __('site.nav.language') }}">
                        <x-site.icon name="globe" class="size-[1.125rem]" />
                        <span class="sr-only">{{ __('site.nav.language') }}</span>
                    </summary>
                    <div class="menu-panel w-56" role="group" aria-label="{{ __('site.nav.language') }}">
                        @foreach ($siteLocales as $code => $label)
                            <a href="{{ route('locale.switch', $code) }}" hreflang="{{ $code }}" lang="{{ $code }}" class="menu-item justify-between"
                               @if (app()->getLocale() === $code) aria-current="true" @endif>
                                {{ $label }}
                                @if (app()->getLocale() === $code)
                                    <x-site.icon name="check" class="size-4" :stroke="2.25" />
                                @else
                                    <span class="text-xs font-semibold text-muted">{{ strtoupper($code) }}</span>
                                @endif
                            </a>
                        @endforeach
                    </div>
                </details>

                {{-- Menu pil akun, seperti Airbnb. Di layar kecil, menu ini juga memuat semua tautan situs. --}}
                <details class="group relative ml-1" data-dropdown>
                    <summary class="flex cursor-pointer list-none items-center gap-3 rounded-full border border-line bg-white py-1.5 pr-1.5 pl-3.5 transition-shadow duration-200 hover:shadow-pill group-open:shadow-pill">
                        <x-site.icon name="menu" class="size-4" :stroke="2" />
                        @if ($member)
                            <span class="flex size-8 items-center justify-center rounded-full bg-ink text-sm font-semibold text-white" aria-hidden="true">{{ $initial }}</span>
                        @else
                            <x-site.icon name="avatar" class="size-8 text-muted" />
                        @endif
                        <span class="sr-only">{{ __('site.nav.menu') }}</span>
                    </summary>

                    <div class="menu-panel max-h-[80vh] w-72 overflow-y-auto">
                        <div class="lg:hidden">
                            @foreach ($menu as $item)
                                @if ($item['children'] ?? null)
                                    <p class="px-4 pt-3 pb-1 text-xs font-semibold text-muted">{{ $item['label'] }}</p>
                                    @foreach ($item['children'] as $child)
                                        <a href="{{ $child['url'] }}" class="menu-item pl-6" @if ($child['active'] ?? false) aria-current="page" @endif>{{ $child['label'] }}</a>
                                    @endforeach
                                @else
                                    <a href="{{ $item['url'] }}" class="menu-item" @if ($item['active']) aria-current="page" @endif>
                                        <x-site.icon :name="$item['icon']" class="size-4.5" />
                                        {{ $item['label'] }}
                                    </a>
                                @endif
                            @endforeach
                            <hr class="menu-divider">
                        </div>

                        @if ($member)
                            <p class="truncate px-4 pt-2 pb-1 text-xs font-semibold text-muted">{{ $member->displayName() }}</p>
                            <a href="{{ route('profile.edit') }}" class="menu-item" @if (request()->routeIs('profile.edit')) aria-current="page" @endif>
                                <x-site.icon name="user" class="size-4.5" />
                                {{ __('site.nav.profile') }}
                            </a>
                            <a href="{{ route('bookings.index') }}" class="menu-item" @if (request()->routeIs('bookings.index')) aria-current="page" @endif>
                                <x-site.icon name="receipt" class="size-4.5" />
                                {{ __('site.nav.bookings') }}
                            </a>
                            <hr class="menu-divider">
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="menu-item cursor-pointer">
                                    <x-site.icon name="logout" class="size-4.5" />
                                    {{ __('site.nav.logout') }}
                                </button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="menu-item font-semibold" @if (request()->routeIs('login')) aria-current="page" @endif>
                                <x-site.icon name="user" class="size-4.5" />
                                {{ __('site.nav.login') }}
                            </a>
                        @endif

                        <div class="lg:hidden">
                            @if ($hotelLinks !== [])
                                <hr class="menu-divider">
                                <p class="px-4 pt-2 pb-1 text-xs font-semibold text-muted">{{ __('site.nav.hotels') }}</p>
                                @foreach ($hotelLinks as $link)
                                    <a href="{{ $link['url'] }}" class="menu-item">
                                        <x-site.hotel-logo :src="$link['logo']" />
                                        {{ $link['label'] }}
                                    </a>
                                @endforeach
                            @endif

                            <hr class="menu-divider">
                            <p class="px-4 pt-2 pb-1 text-xs font-semibold text-muted">{{ __('site.nav.language') }}</p>
                            <div class="flex flex-wrap gap-2 px-4 pt-1 pb-2">
                                @foreach ($siteLocales as $code => $label)
                                    <a href="{{ route('locale.switch', $code) }}" hreflang="{{ $code }}" lang="{{ $code }}" class="chip"
                                       @if (app()->getLocale() === $code) aria-current="true" @endif>
                                        {{ $label }}
                                    </a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </details>
            </div>
        </div>
    </header>

    {{-- Pengingat verifikasi untuk member yang belum memverifikasi email, dan hasil verifikasi atau pengiriman ulang. --}}
    @if ($member && ! $member->hasVerifiedEmail())
        <div class="border-b border-warning/20 bg-warning-soft">
            <div class="container-page flex flex-wrap items-center justify-between gap-x-6 gap-y-2 py-3 text-sm text-[#5c3500]">
                <p class="flex items-start gap-2.5">
                    <x-site.icon name="mail" class="mt-px size-4.5" />
                    {{ __('site.verify.banner') }}
                </p>
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="cursor-pointer font-semibold underline underline-offset-[3px] hover:no-underline">{{ __('site.verify.resend') }}</button>
                </form>
            </div>
        </div>
    @endif
    @if (session('verification_status'))
        <div role="status" class="border-b border-success/20 bg-success-soft">
            <p class="container-page flex items-start gap-2.5 py-3 text-sm text-[#0b4f0e]">
                <x-site.icon name="check-circle" class="mt-px size-4.5" />
                {{ session('verification_status') }}
            </p>
        </div>
    @endif

    <main id="isi" class="flex-1">
        {{ $slot }}
    </main>

    <footer class="border-t border-line bg-soft text-sm text-ink">
        <div class="container-page grid gap-10 py-12 sm:grid-cols-2 lg:grid-cols-4 lg:py-14">
            <div class="lg:pr-6">
                @if ($logo)
                    <img src="{{ $logo }}" alt="" class="h-11 w-auto">
                @endif
                <p @class(['text-base font-bold tracking-[-0.01em]', 'mt-4' => $logo])>{{ $siteName }}</p>
                @if ($siteHotel?->address)
                    <p class="mt-3 flex items-start gap-2 leading-relaxed text-muted">
                        <x-site.icon name="map-pin" class="mt-0.5 size-4" />
                        {{ $siteHotel->address }}
                    </p>
                @endif
            </div>

            @if ($siteHotel)
                <div>
                    <h2 class="font-semibold">{{ __('site.footer.explore') }}</h2>
                    <ul class="mt-4 space-y-3 text-ink-soft">
                        @foreach ($menu as $item)
                            @if ($url = $item['url'] ?? ($item['children'][0]['url'] ?? null))
                                <li><a href="{{ $url }}" class="hover:text-ink hover:underline">{{ $item['label'] }}</a></li>
                            @endif
                        @endforeach
                    </ul>
                </div>

                <div>
                    <h2 class="font-semibold">{{ __('site.footer.contact') }}</h2>
                    <ul class="mt-4 space-y-3 text-ink-soft">
                        @foreach ($phones as $phone)
                            <li>
                                <a href="{{ \App\Support\PhoneNumber::telUri($phone) }}" class="inline-flex items-center gap-2 hover:text-ink hover:underline">
                                    <x-site.icon name="phone" class="size-4" />
                                    {{ $phone }}
                                </a>
                            </li>
                        @endforeach
                        @if ($siteHotel->email)
                            <li>
                                <a href="mailto:{{ $siteHotel->email }}" class="inline-flex items-center gap-2 break-all hover:text-ink hover:underline">
                                    <x-site.icon name="mail" class="size-4" />
                                    {{ $siteHotel->email }}
                                </a>
                            </li>
                        @endif
                    </ul>
                </div>

                @if ($siteHotel->social_links)
                    <div>
                        <h2 class="font-semibold">{{ __('site.footer.social') }}</h2>
                        <ul class="mt-4 space-y-3 text-ink-soft">
                            @foreach ($siteHotel->social_links as $network => $link)
                                <li>
                                    <a href="{{ $link['url'] }}" rel="noopener noreferrer" target="_blank" class="inline-flex items-center gap-2 hover:text-ink hover:underline">
                                        @if (in_array($network, ['facebook', 'instagram', 'twitter', 'youtube'], true))
                                            <x-site.icon :name="$network" class="size-4" />
                                        @endif
                                        <span><span class="font-semibold text-ink capitalize">{{ $network }}</span>@if (! empty($link['label'])) · {{ $link['label'] }}@endif</span>
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @else
                <div class="sm:col-span-1 lg:col-span-3">
                    <h2 class="font-semibold">{{ __('site.footer.group') }}</h2>
                    <ul class="mt-4 grid gap-3 text-ink-soft sm:grid-cols-2 lg:grid-cols-3">
                        @foreach ($siteHotels as $hotel)
                            <li>
                                @if ($hotel->url())
                                    <a href="{{ $hotel->url() }}" class="hover:text-ink hover:underline">{{ $hotel->name }}</a>
                                @else
                                    {{ $hotel->name }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <div class="border-t border-line">
            <div class="container-page flex flex-col gap-4 py-6 text-ink-soft md:flex-row md:items-center md:justify-between">
                <p>
                    &copy; {{ now()->year }} {{ $siteName }}. {{ __('site.footer.rights') }}
                    <span aria-hidden="true" class="mx-1.5">·</span>
                    <a href="{{ route('privacy') }}" class="hover:text-ink hover:underline">{{ __('site.footer.privacy') }}</a>
                </p>
                <div class="flex items-center gap-4 font-semibold text-ink" role="group" aria-label="{{ __('site.nav.language') }}">
                    <x-site.icon name="globe" class="size-4" />
                    @foreach ($siteLocales as $code => $label)
                        <a href="{{ route('locale.switch', $code) }}" hreflang="{{ $code }}" lang="{{ $code }}"
                           @if (app()->getLocale() === $code) aria-current="true" @endif
                           @class(['underline underline-offset-[3px]' => app()->getLocale() === $code, 'text-muted hover:text-ink hover:underline' => app()->getLocale() !== $code])>
                            {{ $label }}
                        </a>
                    @endforeach
                </div>
            </div>
        </div>
    </footer>

    @if ($whatsapp)
        <a href="{{ $whatsapp }}" rel="noopener noreferrer" target="_blank" aria-label="{{ __('site.whatsapp') }}" title="{{ __('site.whatsapp') }}"
           @class(['fixed right-5 z-40 flex size-14 items-center justify-center rounded-full bg-[#25d366] text-white shadow-float transition-transform duration-200 ease-standard hover:scale-105 active:scale-95', 'bottom-5' => ! $bottomBar, 'bottom-24 lg:bottom-5' => $bottomBar])>
            <x-site.icon name="whatsapp" class="size-7" />
        </a>
    @endif

    {{-- Penampil foto layar penuh, seperti penampil foto listing Airbnb. --}}
    <dialog id="lightbox" aria-label="{{ __('site.lightbox.label') }}" data-counter="{{ __('site.lightbox.counter') }}"
            class="fixed inset-0 m-0 h-full max-h-none w-full max-w-none flex-col bg-[#111] p-0 text-white backdrop:bg-black open:flex">
        <div class="grid h-16 shrink-0 grid-cols-[1fr_auto_1fr] items-center px-3 sm:px-6">
            <div>
                <button type="button" data-lightbox-close class="inline-flex cursor-pointer items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold transition-colors hover:bg-white/10 focus-visible:outline-white">
                    <x-site.icon name="x" class="size-4" :stroke="2.25" />
                    {{ __('site.lightbox.close') }}
                </button>
            </div>
            <span data-lightbox-counter class="text-sm font-semibold tabular-nums"></span>
        </div>

        <figure class="flex min-h-0 flex-1 flex-col items-center justify-center px-4 pb-8 sm:px-24">
            <img data-lightbox-image alt="" class="max-h-[calc(100vh-11rem)] w-auto rounded-lg object-contain">
            <figcaption data-lightbox-caption class="mt-4 max-w-2xl text-center text-sm text-white/80"></figcaption>
        </figure>

        <button type="button" data-lightbox-prev aria-label="{{ __('site.lightbox.prev') }}"
                class="absolute top-1/2 left-3 flex size-12 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full border border-white/30 transition-colors hover:bg-white/10 focus-visible:outline-white sm:left-6">
            <x-site.icon name="chevron-left" class="size-5" :stroke="2.25" />
        </button>
        <button type="button" data-lightbox-next aria-label="{{ __('site.lightbox.next') }}"
                class="absolute top-1/2 right-3 flex size-12 -translate-y-1/2 cursor-pointer items-center justify-center rounded-full border border-white/30 transition-colors hover:bg-white/10 focus-visible:outline-white sm:right-6">
            <x-site.icon name="chevron-right" class="size-5" :stroke="2.25" />
        </button>
    </dialog>
</body>
</html>
