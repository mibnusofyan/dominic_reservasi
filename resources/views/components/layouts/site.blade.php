@props(['title' => null, 'description' => null, 'image' => null])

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

    // Urutan mengikuti situs lama: Beranda, Hotel, Kamar, Fasilitas, Paket, Promo, Event.
    $menu = [['label' => __('site.nav.home'), 'url' => route('home'), 'active' => request()->routeIs('home')]];

    $hotelLinks = $otherHotels->filter(fn ($other) => $other->url() !== null)
        ->map(fn ($other) => ['label' => $other->name, 'url' => $other->url()])->values()->all();

    if ($hotelLinks !== []) {
        $menu[] = ['label' => __('site.nav.hotels'), 'active' => false, 'children' => $hotelLinks];
    }

    if ($siteHotel) {
        $menu[] = ['label' => __('site.nav.rooms'), 'url' => route('rooms.index'), 'active' => request()->routeIs('rooms.*')];

        $facilityLinks = $siteGalleryCategories->map(fn ($category) => [
            'label' => $category->name,
            'url' => route('gallery.show', $category->urlKey()),
            'active' => request()->routeIs('gallery.show') && request()->route('category') === $category->urlKey(),
        ])->all();

        $menu[] = $facilityLinks === []
            ? ['label' => __('site.nav.facilities'), 'url' => route('facilities.index'), 'active' => request()->routeIs('facilities.*', 'gallery.*')]
            : ['label' => __('site.nav.facilities'), 'active' => request()->routeIs('facilities.*', 'gallery.*'), 'children' => array_merge(
                [['label' => __('site.nav.all_facilities'), 'url' => route('facilities.index'), 'active' => request()->routeIs('facilities.*')]],
                $facilityLinks,
            )];

        foreach (['packages' => $siteHasPackages, 'promos' => $siteHasPromos, 'events' => $siteHasEvents] as $section => $visible) {
            if ($visible) {
                $menu[] = ['label' => __('site.nav.'.$section), 'url' => route($section.'.index'), 'active' => request()->routeIs($section.'.*')];
            }
        }
    }
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' — '.$siteName : $siteName }}</title>
    @php
        $metaDescription = $description ?: $siteDescription;
        $metaImage = $image ?: $siteImage;
        $canonical = \App\Support\Seo::canonicalUrl();
    @endphp
    <meta name="description" content="{{ $metaDescription }}">
    <link rel="canonical" href="{{ $canonical }}">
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
<body class="flex min-h-screen flex-col bg-white font-sans text-stone-800 antialiased">
    <a href="#isi" class="sr-only focus:not-sr-only focus:absolute focus:top-2 focus:left-2 focus:z-50 focus:rounded-sm focus:bg-white focus:px-3 focus:py-2 focus:text-sm focus:shadow">
        {{ __('site.skip') }}
    </a>

    <header class="sticky top-0 z-40 border-b border-stone-200 bg-white/95 backdrop-blur">
        <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-4 py-3">
            <a href="{{ route('home') }}" class="flex items-center gap-3">
                @if ($logo)
                    <img src="{{ $logo }}" alt="{{ $siteName }}" class="h-11 w-auto">
                @else
                    <span class="font-display text-lg font-bold tracking-wide text-heading uppercase">{{ $siteName }}</span>
                @endif
            </a>

            {{-- Menu layar lebar --}}
            <nav aria-label="{{ __('site.nav.menu') }}" class="hidden items-center gap-5 text-xs font-black tracking-wide text-heading uppercase lg:flex">
                @foreach ($menu as $item)
                    @if ($item['children'] ?? null)
                        <details class="group relative" data-dropdown>
                            <summary @class(['flex cursor-pointer list-none items-center gap-1 hover:text-brand-600', 'text-brand-600' => $item['active']])>
                                {{ $item['label'] }}
                                <svg class="size-3 transition-transform group-open:rotate-180" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true"><path d="M6 8.5 1.5 4h9z"/></svg>
                            </summary>
                            {{-- Menu ada di sisi kanan kepala halaman, jadi daftar dibuka ke arah kiri supaya tidak keluar layar. --}}
                            <ul class="absolute right-0 z-10 mt-3 max-h-[70vh] w-64 overflow-y-auto rounded-sm border border-stone-200 bg-white py-2 shadow-lg">
                                @foreach ($item['children'] as $child)
                                    <li>
                                        <a href="{{ $child['url'] }}" @if ($child['active'] ?? false) aria-current="page" @endif
                                           @class(['block px-4 py-2 font-bold tracking-normal normal-case hover:bg-stone-50 hover:text-brand-600', 'text-brand-600' => $child['active'] ?? false])>
                                            {{ $child['label'] }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </details>
                    @else
                        <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                           @class(['hover:text-brand-600', 'text-brand-600' => $item['active']])>
                            {{ $item['label'] }}
                        </a>
                    @endif
                @endforeach

                @if ($member)
                    <details class="group relative" data-dropdown>
                        <summary class="flex cursor-pointer list-none items-center gap-1 hover:text-brand-600">
                            {{ __('site.nav.account') }}
                            <svg class="size-3 transition-transform group-open:rotate-180" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true"><path d="M6 8.5 1.5 4h9z"/></svg>
                        </summary>
                        <div class="absolute right-0 z-10 mt-3 w-64 rounded-sm border border-stone-200 bg-white py-2 shadow-lg">
                            <p class="truncate px-4 py-2 font-bold tracking-normal text-stone-600 normal-case">{{ $member->displayName() }}</p>
                            <a href="{{ route('profile.edit') }}" @if (request()->routeIs('profile.edit')) aria-current="page" @endif
                               @class(['block px-4 py-2 font-bold tracking-normal normal-case hover:bg-stone-50 hover:text-brand-600', 'text-brand-600' => request()->routeIs('profile.edit')])>
                                {{ __('site.nav.profile') }}
                            </a>
                            <a href="{{ route('bookings.index') }}" @if (request()->routeIs('bookings.index')) aria-current="page" @endif
                               @class(['block px-4 py-2 font-bold tracking-normal normal-case hover:bg-stone-50 hover:text-brand-600', 'text-brand-600' => request()->routeIs('bookings.index')])>
                                {{ __('site.nav.bookings') }}
                            </a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="block w-full px-4 py-2 text-left font-bold tracking-normal normal-case hover:bg-stone-50 hover:text-brand-600">
                                    {{ __('site.nav.logout') }}
                                </button>
                            </form>
                        </div>
                    </details>
                @else
                    <a href="{{ route('login') }}" @if (request()->routeIs('login')) aria-current="page" @endif
                       @class(['hover:text-brand-600', 'text-brand-600' => request()->routeIs('login')])>
                        {{ __('site.nav.login') }}
                    </a>
                @endif

                <div class="flex items-center gap-2 border-l border-stone-200 pl-5" role="group" aria-label="{{ __('site.nav.language') }}">
                    @foreach ($siteLocales as $code => $label)
                        <a href="{{ route('locale.switch', $code) }}" hreflang="{{ $code }}" lang="{{ $code }}" title="{{ $label }}"
                           @if (app()->getLocale() === $code) aria-current="true" @endif
                           @class(['rounded-sm px-1.5 py-0.5', 'bg-brand-500 text-white' => app()->getLocale() === $code, 'hover:text-brand-600' => app()->getLocale() !== $code])>
                            {{ strtoupper($code) }}
                        </a>
                    @endforeach
                </div>
            </nav>

            {{-- Menu layar kecil --}}
            <details class="relative lg:hidden" data-dropdown>
                <summary class="cursor-pointer list-none rounded-sm border border-stone-300 px-3 py-2 text-xs font-black tracking-wide text-heading uppercase">
                    {{ __('site.nav.menu') }}
                </summary>
                <div class="absolute right-0 z-10 mt-2 max-h-[80vh] w-72 overflow-y-auto rounded-sm border border-stone-200 bg-white p-4 text-sm shadow-lg">
                    @foreach ($menu as $item)
                        @if ($item['children'] ?? null)
                            <p class="mt-3 text-xs font-black tracking-wide text-heading uppercase">{{ $item['label'] }}</p>
                            @foreach ($item['children'] as $child)
                                <a href="{{ $child['url'] }}" @if ($child['active'] ?? false) aria-current="page" @endif
                                   @class(['block py-2 pl-2', 'font-bold text-brand-600' => $child['active'] ?? false])>{{ $child['label'] }}</a>
                            @endforeach
                        @else
                            <a href="{{ $item['url'] }}" @if ($item['active']) aria-current="page" @endif
                               @class(['block py-2 font-bold', 'text-brand-600' => $item['active']])>{{ $item['label'] }}</a>
                        @endif
                    @endforeach

                    <p class="mt-3 text-xs font-black tracking-wide text-heading uppercase">{{ __('site.nav.account') }}</p>
                    @if ($member)
                        <p class="truncate py-2 pl-2 text-stone-600">{{ $member->displayName() }}</p>
                        <a href="{{ route('profile.edit') }}" @if (request()->routeIs('profile.edit')) aria-current="page" @endif
                           @class(['block py-2 pl-2 font-bold', 'text-brand-600' => request()->routeIs('profile.edit')])>{{ __('site.nav.profile') }}</a>
                        <a href="{{ route('bookings.index') }}" @if (request()->routeIs('bookings.index')) aria-current="page" @endif
                           @class(['block py-2 pl-2 font-bold', 'text-brand-600' => request()->routeIs('bookings.index')])>{{ __('site.nav.bookings') }}</a>
                        <form method="POST" action="{{ route('logout') }}">
                            @csrf
                            <button type="submit" class="block py-2 pl-2 font-bold">{{ __('site.nav.logout') }}</button>
                        </form>
                    @else
                        <a href="{{ route('login') }}" @if (request()->routeIs('login')) aria-current="page" @endif
                           @class(['block py-2 pl-2', 'font-bold text-brand-600' => request()->routeIs('login')])>{{ __('site.nav.login') }}</a>
                    @endif

                    <p class="mt-3 text-xs font-black tracking-wide text-heading uppercase">{{ __('site.nav.language') }}</p>
                    <div class="mt-2 flex gap-2">
                        @foreach ($siteLocales as $code => $label)
                            <a href="{{ route('locale.switch', $code) }}" hreflang="{{ $code }}" lang="{{ $code }}"
                               @if (app()->getLocale() === $code) aria-current="true" @endif
                               @class(['rounded-sm border px-3 py-1.5', 'border-brand-500 bg-brand-500 text-white' => app()->getLocale() === $code, 'border-stone-300' => app()->getLocale() !== $code])>
                                {{ $label }}
                            </a>
                        @endforeach
                    </div>
                </div>
            </details>
        </div>
    </header>

    {{-- Pengingat verifikasi untuk member yang belum memverifikasi email, dan hasil verifikasi atau pengiriman ulang. --}}
    @if ($member && ! $member->hasVerifiedEmail())
        <div class="border-b border-amber-200 bg-amber-50">
            <div class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-x-4 gap-y-2 px-4 py-3 text-sm text-amber-900">
                <p>{{ __('site.verify.banner') }}</p>
                <form method="POST" action="{{ route('verification.send') }}">
                    @csrf
                    <button type="submit" class="font-bold underline hover:no-underline">{{ __('site.verify.resend') }}</button>
                </form>
            </div>
        </div>
    @endif
    @if (session('verification_status'))
        <div role="status" class="border-b border-green-200 bg-green-50">
            <p class="mx-auto max-w-6xl px-4 py-3 text-sm text-green-900">{{ session('verification_status') }}</p>
        </div>
    @endif

    <main id="isi" class="flex-1">
        {{ $slot }}
    </main>

    <footer class="border-t border-stone-200 bg-stone-50 text-sm text-stone-600">
        <div class="mx-auto grid max-w-6xl gap-10 px-4 py-12 md:grid-cols-3">
            <div>
                @if ($logo)
                    <img src="{{ $logo }}" alt="" class="h-11 w-auto">
                @endif
                <p class="mt-4 font-display font-bold text-stone-800">{{ $siteName }}</p>
                @if ($siteHotel?->address)
                    <p class="mt-2 leading-relaxed">{{ $siteHotel->address }}</p>
                @endif
            </div>

            @if ($siteHotel)
                <div>
                    <h2 class="font-display text-sm font-bold tracking-wide text-heading uppercase">{{ __('site.footer.contact') }}</h2>
                    <ul class="mt-4 space-y-2">
                        @foreach ($phones as $phone)
                            <li><a href="{{ \App\Support\PhoneNumber::telUri($phone) }}" class="hover:text-brand-600">{{ $phone }}</a></li>
                        @endforeach
                        @if ($siteHotel->email)
                            <li><a href="mailto:{{ $siteHotel->email }}" class="break-all hover:text-brand-600">{{ $siteHotel->email }}</a></li>
                        @endif
                    </ul>
                </div>

                @if ($siteHotel->social_links)
                    <div>
                        <h2 class="font-display text-sm font-bold tracking-wide text-heading uppercase">{{ __('site.footer.social') }}</h2>
                        <ul class="mt-4 space-y-2">
                            @foreach ($siteHotel->social_links as $network => $link)
                                <li>
                                    <a href="{{ $link['url'] }}" rel="noopener noreferrer" target="_blank" class="hover:text-brand-600">
                                        <span class="font-bold capitalize">{{ $network }}</span>
                                        @if (! empty($link['label'])) · {{ $link['label'] }} @endif
                                    </a>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            @else
                <div class="md:col-span-2">
                    <h2 class="font-display text-sm font-bold tracking-wide text-heading uppercase">{{ __('site.footer.group') }}</h2>
                    <ul class="mt-4 grid gap-2 sm:grid-cols-2">
                        @foreach ($siteHotels as $hotel)
                            <li>
                                @if ($hotel->url())
                                    <a href="{{ $hotel->url() }}" class="hover:text-brand-600">{{ $hotel->name }}</a>
                                @else
                                    {{ $hotel->name }}
                                @endif
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>

        <div class="border-t border-stone-200 py-5 text-center text-xs text-stone-500">
            &copy; {{ now()->year }} {{ $siteName }}. {{ __('site.footer.rights') }}
            <span aria-hidden="true" class="mx-1">·</span>
            <a href="{{ route('privacy') }}" class="underline hover:text-brand-600">{{ __('site.footer.privacy') }}</a>
        </div>
    </footer>

    @if ($whatsapp)
        <a href="{{ $whatsapp }}" rel="noopener noreferrer" target="_blank" aria-label="{{ __('site.whatsapp') }}"
           class="fixed right-5 bottom-5 z-40 flex size-14 items-center justify-center rounded-full bg-[#25d366] text-white shadow-lg transition-transform hover:scale-105 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-stone-900">
            <svg class="size-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1-.2.2-.6.8-.8 1-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.5l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3-.2.3-.9.9-.9 2.200s1 2.500 1.100 2.700c.1.2 1.900 2.900 4.600 4 .6.300 1.100.400 1.500.500.600.200 1.200.200 1.700.100.500-.100 1.500-.600 1.700-1.200.200-.600.200-1.100.200-1.200-.100-.100-.300-.200-.500-.300Z"/></svg>
        </a>
    @endif
    <dialog id="lightbox" aria-label="{{ __('site.lightbox.label') }}" data-counter="{{ __('site.lightbox.counter') }}"
            class="fixed inset-0 m-0 h-full max-h-none w-full max-w-none items-center justify-center bg-black/90 p-4 text-white backdrop:bg-transparent open:flex">
        <figure class="flex max-h-full max-w-5xl flex-col items-center">
            <img data-lightbox-image alt="" class="max-h-[80vh] w-auto rounded-sm object-contain">
            <figcaption class="mt-3 text-center text-sm">
                <span data-lightbox-caption></span>
                <span data-lightbox-counter class="ml-2 text-white/70"></span>
            </figcaption>
        </figure>

        <button type="button" data-lightbox-close aria-label="{{ __('site.lightbox.close') }}"
                class="absolute top-4 right-4 flex size-11 items-center justify-center rounded-full bg-white/10 hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white">
            <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" aria-hidden="true"><path d="M5 5l10 10M15 5 5 15"/></svg>
        </button>
        <button type="button" data-lightbox-prev aria-label="{{ __('site.lightbox.prev') }}"
                class="absolute top-1/2 left-3 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white">
            <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M12.5 4.5 7 10l5.5 5.5"/></svg>
        </button>
        <button type="button" data-lightbox-next aria-label="{{ __('site.lightbox.next') }}"
                class="absolute top-1/2 right-3 flex size-11 -translate-y-1/2 items-center justify-center rounded-full bg-white/10 hover:bg-white/20 focus-visible:outline-2 focus-visible:outline-white">
            <svg class="size-5" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7.5 4.5 13 10l-5.5 5.5"/></svg>
        </button>
    </dialog>
</body>
</html>
