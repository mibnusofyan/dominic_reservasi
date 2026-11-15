@props(['title' => null, 'description' => null])

@php
    $siteName = $siteHotel?->name ?? config('app.name');
    $logo = $siteHotel?->imageUrl('logo', 'thumb');
    $otherHotels = $siteHotels->reject(fn ($hotel) => $hotel->is($siteHotel));
    $whatsapp = preg_replace('/\D+/', '', (string) $siteHotel?->whatsapp_number);
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title ? $title.' — '.$siteName : $siteName }}</title>
    @if ($description)
        <meta name="description" content="{{ $description }}">
    @endif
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
            <nav aria-label="{{ __('site.nav.menu') }}" class="hidden items-center gap-6 text-xs font-black tracking-wide text-heading uppercase md:flex">
                <a href="{{ route('home') }}" @class(['hover:text-brand-600', 'text-brand-600' => request()->routeIs('home')])>
                    {{ __('site.nav.home') }}
                </a>

                @if ($siteHotel)
                    <a href="{{ route('rooms.index') }}" @class(['hover:text-brand-600', 'text-brand-600' => request()->routeIs('rooms.*')])>
                        {{ __('site.nav.rooms') }}
                    </a>
                @endif

                @if ($otherHotels->isNotEmpty())
                    <details class="group relative">
                        <summary class="flex cursor-pointer list-none items-center gap-1 hover:text-brand-600">
                            {{ __('site.nav.hotels') }}
                            <svg class="size-3 transition-transform group-open:rotate-180" viewBox="0 0 12 12" fill="currentColor" aria-hidden="true"><path d="M6 8.5 1.5 4h9z"/></svg>
                        </summary>
                        <ul class="absolute left-0 z-10 mt-3 w-64 rounded-sm border border-stone-200 bg-white py-2 shadow-lg">
                            @foreach ($otherHotels as $other)
                                @if ($other->url())
                                    <li><a href="{{ $other->url() }}" class="block px-4 py-2 font-bold tracking-normal normal-case hover:bg-stone-50 hover:text-brand-600">{{ $other->name }}</a></li>
                                @endif
                            @endforeach
                        </ul>
                    </details>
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
            <details class="relative md:hidden">
                <summary class="cursor-pointer list-none rounded-sm border border-stone-300 px-3 py-2 text-xs font-black tracking-wide text-heading uppercase">
                    {{ __('site.nav.menu') }}
                </summary>
                <div class="absolute right-0 z-10 mt-2 w-72 rounded-sm border border-stone-200 bg-white p-4 text-sm shadow-lg">
                    <a href="{{ route('home') }}" class="block py-2 font-bold">{{ __('site.nav.home') }}</a>
                    @if ($siteHotel)
                        <a href="{{ route('rooms.index') }}" class="block py-2 font-bold">{{ __('site.nav.rooms') }}</a>
                    @endif

                    @if ($otherHotels->isNotEmpty())
                        <p class="mt-3 text-xs font-black tracking-wide text-heading uppercase">{{ __('site.nav.hotels') }}</p>
                        @foreach ($otherHotels as $other)
                            @if ($other->url())
                                <a href="{{ $other->url() }}" class="block py-2">{{ $other->name }}</a>
                            @endif
                        @endforeach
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
                        @foreach (array_filter([$siteHotel->phone, $siteHotel->mobile_phone]) as $phone)
                            <li><a href="tel:{{ preg_replace('/[^\d+]/', '', $phone) }}" class="hover:text-brand-600">{{ $phone }}</a></li>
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
        </div>
    </footer>

    @if ($whatsapp)
        <a href="https://wa.me/{{ $whatsapp }}" rel="noopener noreferrer" target="_blank" aria-label="{{ __('site.whatsapp') }}"
           class="fixed right-5 bottom-5 z-40 flex size-14 items-center justify-center rounded-full bg-[#25d366] text-white shadow-lg transition-transform hover:scale-105 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-stone-900">
            <svg class="size-7" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1-.2.2-.6.8-.8 1-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.5l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3-.2.3-.9.9-.9 2.200s1 2.500 1.100 2.700c.1.2 1.900 2.900 4.600 4 .6.300 1.100.400 1.500.500.600.200 1.200.200 1.700.100.500-.100 1.500-.600 1.700-1.200.200-.600.200-1.100.200-1.200-.100-.100-.300-.200-.500-.300Z"/></svg>
        </a>
    @endif
</body>
</html>
