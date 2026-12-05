@props(['title', 'breadcrumbs' => [], 'intro' => null, 'wide' => false, 'icon' => null])

{{--
    Kartu formulir akun seperti jendela "Log in or sign up" Airbnb: bilah judul di tengah bergaris bawah, lalu isi
    formulir. Dipakai halaman masuk, daftar, lupa password, atur ulang password, dan email terkirim.
--}}
<div class="px-5 pt-6 pb-16 sm:px-6 sm:pt-8 lg:pb-24">
    <div @class(['mx-auto w-full', 'max-w-[35rem]' => ! $wide, 'max-w-[44rem]' => $wide])>
        <x-site.breadcrumbs :items="$breadcrumbs" />

        <div class="card-elevated mt-4 overflow-hidden sm:mt-6">
            <div class="border-b border-line-soft px-6 py-4.5 text-center">
                <h1 class="text-base leading-6 font-bold text-ink">{{ $title }}</h1>
            </div>

            <div {{ $attributes->class(['p-6 sm:p-8']) }}>
                @if ($icon)
                    <span class="mb-5 flex size-12 items-center justify-center rounded-full bg-soft text-ink" aria-hidden="true">
                        <x-site.icon :name="$icon" class="size-5.5" :stroke="1.5" />
                    </span>
                @endif
                @if ($intro)
                    <p class="leading-relaxed text-ink-soft">{{ $intro }}</p>
                @endif

                {{ $slot }}
            </div>
        </div>
    </div>
</div>
