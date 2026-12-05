<x-layouts.site :title="__('site.privacy.title')" :description="__('site.privacy.description')">
    <x-site.page-header :title="__('site.privacy.title')" :breadcrumbs="[__('site.privacy.title') => null]" class="container-narrow" />

    {{-- Tata letak artikel Pusat Bantuan Airbnb: daftar isi menempel di kiri, isi artikel selebar bacaan nyaman. --}}
    <div class="container-narrow grid gap-10 pt-8 pb-16 lg:grid-cols-[15rem_minmax(0,1fr)] lg:gap-16 xl:grid-cols-[17rem_minmax(0,1fr)] xl:gap-24">
        @if ($toc !== [])
            <nav aria-labelledby="daftar-isi">
                <div class="rounded-card border border-line p-5 lg:sticky lg:top-28 lg:border-0 lg:p-0">
                    <h2 id="daftar-isi" class="flex items-center gap-2 text-sm font-semibold text-ink">
                        <x-site.icon name="list" class="size-4" />
                        {{ __('site.privacy.contents') }}
                    </h2>
                    <ol class="mt-3 space-y-0.5 text-sm">
                        @foreach ($toc as $item)
                            <li>
                                <a href="#{{ $item['id'] }}" class="-mx-3 block rounded-lg px-3 py-2 leading-5 text-muted transition-colors duration-200 hover:bg-soft hover:text-ink">{{ $item['title'] }}</a>
                            </li>
                        @endforeach
                    </ol>
                </div>
            </nav>
        @endif

        <div @class(['min-w-0', 'lg:col-span-2' => $toc === []])>
            {{--
                Keluaran tanpa escape aman di sini: isinya berasal dari berkas di repositori, bukan dari
                pengunjung atau database, dan dirender dengan HTML mentah dibuang (lihat MarkdownPage).
            --}}
            <article class="prose-site max-w-3xl">{!! $content !!}</article>

            <ul class="mt-10 grid max-w-3xl gap-4 border-t border-line-soft pt-10 sm:grid-cols-2" aria-label="{{ __('site.privacy.contacts') }}">
                @foreach ($hotels as $hotel)
                    <li class="card p-5 text-sm">
                        <p class="flex items-center gap-2 text-base font-semibold text-ink">
                            <x-site.icon name="building" class="size-4.5" />
                            @if ($hotel->url())
                                <a href="{{ $hotel->url() }}" class="hover:underline">{{ $hotel->name }}</a>
                            @else
                                {{ $hotel->name }}
                            @endif
                        </p>
                        <ul class="mt-3 space-y-2 text-muted">
                            @if ($hotel->email)
                                <li class="flex items-center gap-2">
                                    <x-site.icon name="mail" class="size-4" />
                                    <a href="mailto:{{ $hotel->email }}" class="break-all hover:text-ink hover:underline">{{ $hotel->email }}</a>
                                </li>
                            @endif
                            @if ($tel = \App\Support\PhoneNumber::telUri($hotel->phone))
                                <li class="flex items-center gap-2">
                                    <x-site.icon name="phone" class="size-4" />
                                    <a href="{{ $tel }}" class="hover:text-ink hover:underline">{{ $hotel->phone }}</a>
                                </li>
                            @endif
                        </ul>
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</x-layouts.site>
