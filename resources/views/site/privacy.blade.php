<x-layouts.site :title="__('site.privacy.title')" :description="__('site.privacy.description')">
    <x-site.page-header :title="__('site.privacy.title')" :breadcrumbs="[__('site.privacy.title') => null]" />

    <div class="mx-auto grid max-w-6xl gap-10 px-4 py-12 lg:grid-cols-4">
        @if ($toc !== [])
            <nav aria-labelledby="daftar-isi" class="lg:col-span-1">
                <div class="lg:sticky lg:top-24">
                    <h2 id="daftar-isi" class="text-xs font-black tracking-wide text-heading uppercase">{{ __('site.privacy.contents') }}</h2>
                    <ol class="mt-3 space-y-2 text-sm">
                        @foreach ($toc as $item)
                            <li><a href="#{{ $item['id'] }}" class="text-stone-600 hover:text-brand-600 hover:underline">{{ $item['title'] }}</a></li>
                        @endforeach
                    </ol>
                </div>
            </nav>
        @endif

        <div @class(['lg:col-span-3' => $toc !== [], 'lg:col-span-4' => $toc === []])>
            {{--
                Keluaran tanpa escape aman di sini: isinya berasal dari berkas di repositori, bukan dari
                pengunjung atau database, dan dirender dengan HTML mentah dibuang (lihat MarkdownPage).
            --}}
            <article class="prose-site max-w-3xl">{!! $content !!}</article>

            <ul class="mt-6 grid max-w-3xl gap-4 sm:grid-cols-2" aria-label="{{ __('site.privacy.contacts') }}">
                @foreach ($hotels as $hotel)
                    <li class="rounded-sm border border-stone-200 bg-stone-50 p-5 text-sm">
                        <p class="font-display font-bold text-stone-800">
                            @if ($hotel->url())
                                <a href="{{ $hotel->url() }}" class="hover:text-brand-600">{{ $hotel->name }}</a>
                            @else
                                {{ $hotel->name }}
                            @endif
                        </p>
                        <ul class="mt-2 space-y-1 text-stone-600">
                            @if ($hotel->email)
                                <li><a href="mailto:{{ $hotel->email }}" class="break-all hover:text-brand-600">{{ $hotel->email }}</a></li>
                            @endif
                            @if ($hotel->phone)
                                <li><a href="tel:{{ preg_replace('/[^\d+]/', '', $hotel->phone) }}" class="hover:text-brand-600">{{ $hotel->phone }}</a></li>
                            @endif
                        </ul>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</x-layouts.site>
