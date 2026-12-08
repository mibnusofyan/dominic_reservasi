{{--
    Logo hotel untuk daftar hotel di menu: kotak putih berukuran tetap, jadi nama hotel di sebelahnya tetap sejajar
    walau logo ada yang persegi dan ada yang melebar. Hotel tanpa logo memakai ikon gedung. Hanya hiasan: nama hotel
    selalu tertulis di sebelahnya. Menu yang tertutup tidak memuat logonya (loading="lazy") sampai dibuka.
--}}
@props(['src' => null])

<span {{ $attributes->class(['flex h-10 w-16 shrink-0 items-center justify-center rounded-lg border border-line-soft bg-white p-1']) }}>
    @if ($src)
        <img src="{{ $src }}" alt="" loading="lazy" class="size-full object-contain">
    @else
        <x-site.icon name="building" class="size-4.5 text-muted" />
    @endif
</span>
