@php
    // Di layar kecil hanya halaman pertama, terakhir, dan tetangga halaman aktif yang tampil, seperti paginasi
    // Airbnb di ponsel; layar lebar memakai jendela halaman bawaan Laravel ($elements).
    $current = $paginator->currentPage();
    $last = $paginator->lastPage();
    $compact = collect([1, $current - 1, $current, $current + 1, $last])
        ->filter(fn (int $page) => $page >= 1 && $page <= $last)
        ->unique()
        ->sort()
        ->values();

    $circle = 'flex size-9 items-center justify-center rounded-full text-sm transition-colors duration-200';
@endphp

@if ($paginator->hasPages())
    {{-- Paginasi seperti hasil pencarian Airbnb: angka dalam lingkaran, halaman aktif berlatar hitam. --}}
    <nav role="navigation" aria-label="{{ __('pagination.label') }}" class="flex flex-col items-center gap-3">
        <div class="flex items-center gap-1 sm:gap-2">
            @if ($paginator->onFirstPage())
                <span aria-disabled="true" aria-label="{{ __('pagination.previous_page') }}" class="{{ $circle }} cursor-not-allowed text-line">
                    <x-site.icon name="chevron-left" class="size-4" :stroke="2.5" />
                </span>
            @else
                <a href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('pagination.previous_page') }}" class="{{ $circle }} text-ink hover:bg-mist">
                    <x-site.icon name="chevron-left" class="size-4" :stroke="2.5" />
                </a>
            @endif

            <ul class="hidden items-center gap-1 sm:flex">
                @foreach ($elements as $element)
                    @if (is_string($element))
                        <li aria-hidden="true" class="{{ $circle }} text-muted">{{ $element }}</li>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            <li>
                                @if ($page == $current)
                                    <span aria-current="page" class="{{ $circle }} bg-ink font-semibold text-white">{{ $page }}</span>
                                @else
                                    <a href="{{ $url }}" aria-label="{{ __('pagination.page', ['page' => $page]) }}" class="{{ $circle }} font-medium text-ink hover:bg-mist">{{ $page }}</a>
                                @endif
                            </li>
                        @endforeach
                    @endif
                @endforeach
            </ul>

            <ul class="flex items-center gap-1 sm:hidden">
                @foreach ($compact as $page)
                    @if (! $loop->first && $page - $compact[$loop->index - 1] > 1)
                        <li aria-hidden="true" class="{{ $circle }} size-8 text-muted">…</li>
                    @endif
                    <li>
                        @if ($page == $current)
                            <span aria-current="page" class="{{ $circle }} size-8 bg-ink font-semibold text-white">{{ $page }}</span>
                        @else
                            <a href="{{ $paginator->url($page) }}" aria-label="{{ __('pagination.page', ['page' => $page]) }}" class="{{ $circle }} size-8 font-medium text-ink hover:bg-mist">{{ $page }}</a>
                        @endif
                    </li>
                @endforeach
            </ul>

            @if ($paginator->hasMorePages())
                <a href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('pagination.next_page') }}" class="{{ $circle }} text-ink hover:bg-mist">
                    <x-site.icon name="chevron-right" class="size-4" :stroke="2.5" />
                </a>
            @else
                <span aria-disabled="true" aria-label="{{ __('pagination.next_page') }}" class="{{ $circle }} cursor-not-allowed text-line">
                    <x-site.icon name="chevron-right" class="size-4" :stroke="2.5" />
                </span>
            @endif
        </div>

        @if ($paginator->firstItem())
            <p class="text-sm text-muted">
                {{ __('pagination.summary', ['first' => $paginator->firstItem(), 'last' => $paginator->lastItem(), 'total' => $paginator->total()]) }}
            </p>
        @endif
    </nav>
@endif
