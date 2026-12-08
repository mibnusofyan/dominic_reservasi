{{--
    Ikon garis design system: kanvas 24×24, garis 1,75 dengan ujung membulat, warna mengikuti teks (currentColor).
    Hanya hiasan: teks tombol atau label di sebelahnya yang dibaca pembaca layar. Ukuran bawaan size-5.
--}}
@props(['name', 'stroke' => 1.75])

<svg {{ $attributes->class(['size-5' => ! $attributes->has('class'), 'shrink-0'])->merge(['viewBox' => '0 0 24 24', 'fill' => 'none', 'stroke' => 'currentColor', 'stroke-width' => $stroke, 'stroke-linecap' => 'round', 'stroke-linejoin' => 'round', 'aria-hidden' => 'true', 'focusable' => 'false']) }}>
    @switch($name)
        @case('home')
            <path d="M3.5 10.5 12 3.75l8.5 6.75"/><path d="M5.75 9v10.25c0 .55.45 1 1 1h3.5v-5.5h3.5v5.5h3.5c.55 0 1-.45 1-1V9"/>
            @break
        @case('bed')
            <path d="M3 5v14"/><path d="M3 15h18v4"/><path d="M21 15v-2a3 3 0 0 0-3-3h-7v5"/><circle cx="7" cy="11.5" r="1.75"/>
            @break
        @case('sparkles')
            <path d="M10.5 3.75 12.1 8.4l4.65 1.6-4.65 1.6-1.6 4.65-1.6-4.65L4.25 10l4.65-1.6z"/><path d="m18 14.5.8 2.2 2.2.8-2.2.8-.8 2.2-.8-2.2-2.2-.8 2.2-.8z"/>
            @break
        @case('gift')
            <rect x="3.5" y="8" width="17" height="4" rx="1"/><path d="M5 12v7.5a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V12"/><path d="M12 8v12.5"/><path d="M12 8S10.5 3.5 8 4.25 7.5 8 12 8Zm0 0s1.5-4.5 4-3.75S16.5 8 12 8Z"/>
            @break
        @case('tag')
            <path d="M3.75 12.6V4.75a1 1 0 0 1 1-1h7.85a1 1 0 0 1 .7.3l7.5 7.5a1 1 0 0 1 0 1.4l-7.85 7.85a1 1 0 0 1-1.4 0l-7.5-7.5a1 1 0 0 1-.3-.7Z"/><circle cx="8.5" cy="8.5" r="1.5"/>
            @break
        @case('calendar')
            <rect x="3.75" y="5" width="16.5" height="15.25" rx="2"/><path d="M3.75 9.75h16.5M8 3v4M16 3v4"/>
            @break
        @case('building')
            <path d="M4.5 20.25V5a1 1 0 0 1 1-1h8a1 1 0 0 1 1 1v15.25"/><path d="M14.5 9.5h4a1 1 0 0 1 1 1v9.75"/><path d="M3 20.25h18"/><path d="M8 8h3M8 11.5h3M8 15h3"/>
            @break
        @case('globe')
            <circle cx="12" cy="12" r="8.75"/><path d="M3.25 12h17.5"/><path d="M12 3.25c2.3 2.4 3.5 5.3 3.5 8.75s-1.2 6.35-3.5 8.75c-2.3-2.4-3.5-5.3-3.5-8.75S9.7 5.65 12 3.25Z"/>
            @break
        @case('menu')
            <path d="M4 7h16M4 12h16M4 17h16"/>
            @break
        @case('avatar')
            <path fill="currentColor" stroke="none" fill-rule="evenodd" d="M12 0a12 12 0 1 0 0 24 12 12 0 0 0 0-24Zm0 5.5a4 4 0 1 1 0 8 4 4 0 0 1 0-8Zm0 16.5a9.95 9.95 0 0 1-7.2-3.06C6.3 16.6 9 15.25 12 15.25s5.7 1.35 7.2 3.69A9.95 9.95 0 0 1 12 22Z"/>
            @break
        @case('user')
            <circle cx="12" cy="8.5" r="3.75"/><path d="M4.75 20c.9-3.4 3.8-5.5 7.25-5.5s6.35 2.1 7.25 5.5"/>
            @break
        @case('users')
            <circle cx="9" cy="8.5" r="3.25"/><path d="M3 19.5c.6-3 3-4.75 6-4.75s5.4 1.75 6 4.75"/><path d="M15.5 5.6a3.25 3.25 0 0 1 0 5.8M17.5 14.9c1.9.6 3.2 2.2 3.5 4.6"/>
            @break
        @case('search')
            <circle cx="10.75" cy="10.75" r="6.5"/><path d="m15.5 15.5 4.75 4.75"/>
            @break
        @case('chevron-down')
            <path d="m6 9 6 6 6-6"/>
            @break
        @case('chevron-left')
            <path d="m15 18-6-6 6-6"/>
            @break
        @case('chevron-right')
            <path d="m9 18 6-6-6-6"/>
            @break
        @case('arrow-left')
            <path d="M19 12H5m6-6-6 6 6 6"/>
            @break
        @case('arrow-right')
            <path d="M5 12h14m-6-6 6 6-6 6"/>
            @break
        @case('arrow-up-right')
            <path d="M7.5 16.5 16.5 7.5M9 7.5h7.5V15"/>
            @break
        @case('x')
            <path d="M6 6l12 12M18 6 6 18"/>
            @break
        @case('check')
            <path d="m5 12.5 4.5 4.5L19 7.5"/>
            @break
        @case('star')
            <path fill="currentColor" stroke="none" d="m12 2.75 2.83 5.73 6.32.92-4.57 4.46 1.08 6.3L12 17.18l-5.66 2.98 1.08-6.3L2.85 9.4l6.32-.92z"/>
            @break
        @case('map-pin')
            <path d="M12 21s-6.75-5.6-6.75-11.25a6.75 6.75 0 0 1 13.5 0C18.75 15.4 12 21 12 21Z"/><circle cx="12" cy="9.75" r="2.5"/>
            @break
        @case('phone')
            <path d="M5.25 3.75h3l1.5 4.5-2.1 1.4a11 11 0 0 0 6.7 6.7l1.4-2.1 4.5 1.5v3a1.5 1.5 0 0 1-1.5 1.5A16.5 16.5 0 0 1 3.75 5.25a1.5 1.5 0 0 1 1.5-1.5Z"/>
            @break
        @case('mail')
            <rect x="3.25" y="5.25" width="17.5" height="13.5" rx="2"/><path d="m3.75 6.5 8.25 6.25 8.25-6.25"/>
            @break
        @case('moon')
            <path d="M19.5 14.5A8 8 0 0 1 9.5 4.5a8 8 0 1 0 10 10Z"/>
            @break
        @case('door')
            <path d="M6 20.25V4.75a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v15.5"/><path d="M4 20.25h16"/><path d="M14.5 12v.5"/>
            @break
        @case('photo')
            <rect x="3.25" y="4.25" width="17.5" height="15.5" rx="2"/><circle cx="8.75" cy="9.5" r="1.75"/><path d="m20.75 15.5-4.5-4.5-9 9"/>
            @break
        @case('grid')
            <path fill="currentColor" stroke="none" d="M4 4h3v3H4zm6.5 0h3v3h-3zM17 4h3v3h-3zM4 10.5h3v3H4zm6.5 0h3v3h-3zm6.5 0h3v3h-3zM4 17h3v3H4zm6.5 0h3v3h-3zM17 17h3v3h-3z"/>
            @break
        @case('info')
            <circle cx="12" cy="12" r="8.75"/><path d="M12 11v5.5M12 7.75v.01"/>
            @break
        @case('alert')
            <circle cx="12" cy="12" r="8.75"/><path d="M12 7.5V13M12 16.25v.01"/>
            @break
        @case('check-circle')
            <circle cx="12" cy="12" r="8.75"/><path d="m8.25 12.25 2.5 2.5 5-5.25"/>
            @break
        @case('clock')
            <circle cx="12" cy="12" r="8.75"/><path d="M12 7.5V12l3 2"/>
            @break
        @case('receipt')
            <path d="M6 3.75h12a1 1 0 0 1 1 1v15.5l-2.5-1.5-2.25 1.5L12 18.75l-2.25 1.5-2.25-1.5L5 20.25V4.75a1 1 0 0 1 1-1Z"/><path d="M8.5 8.5h7M8.5 12h7M8.5 15.5h4"/>
            @break
        @case('logout')
            <path d="M9.5 19.25H5.75a1 1 0 0 1-1-1V5.75a1 1 0 0 1 1-1H9.5"/><path d="m15 7.5 4.5 4.5-4.5 4.5M19.25 12H9.5"/>
            @break
        @case('lock')
            <rect x="5" y="10.5" width="14" height="10" rx="2"/><path d="M8.25 10.5V7.75a3.75 3.75 0 0 1 7.5 0v2.75"/>
            @break
        @case('card')
            <rect x="3" y="5.5" width="18" height="13" rx="2"/><path d="M3 10h18M7 15h3"/>
            @break
        @case('download')
            <path d="M12 4v11m-4.5-4.5L12 15l4.5-4.5M5 19.5h14"/>
            @break
        @case('pencil')
            <path d="M4.5 19.5h4l10-10a2.83 2.83 0 0 0-4-4l-10 10v4Z"/><path d="m13 7 4 4"/>
            @break
        @case('shield')
            <path d="M12 3.25 4.75 6v5.5c0 4.6 3.1 8.1 7.25 9.25 4.15-1.15 7.25-4.65 7.25-9.25V6L12 3.25Z"/><path d="m9 12 2.25 2.25L15.25 10"/>
            @break
        @case('sort')
            <path d="M7.5 4.5v15M4 8l3.5-3.5L11 8M16.5 19.5v-15M13 16l3.5 3.5L20 16"/>
            @break
        @case('quote')
            <path fill="currentColor" stroke="none" d="M9.5 6C6.4 7.1 4.5 9.7 4.5 13v5h6v-6H7.6c.2-1.9 1.3-3.3 3.1-4.1zm9 0c-3.1 1.1-5 3.7-5 7v5h6v-6h-2.9c.2-1.9 1.3-3.3 3.1-4.1z"/>
            @break
        @case('instagram')
            <rect x="3.5" y="3.5" width="17" height="17" rx="5"/><circle cx="12" cy="12" r="4"/><path d="M17.25 6.75v.01"/>
            @break
        @case('facebook')
            <path d="M14.5 8.25h2.25V4.5H14.5a4 4 0 0 0-4 4v2.25H8.25v3.75h2.25v6h3.75v-6h2.5l.5-3.75h-3v-2a.5.5 0 0 1 .5-.5Z"/>
            @break
        @case('youtube')
            <rect x="2.75" y="5.75" width="18.5" height="12.5" rx="4"/><path d="m10.25 9.5 4.5 2.5-4.5 2.5z"/>
            @break
        @case('twitter')
            <path d="M4.5 4.5h4.25l10.75 15h-4.25zM19.25 4.5l-5.9 6.4M10.6 13.1l-6.1 6.4"/>
            @break
        @case('coffee')
            <path d="M4.5 9h12v5.5a5 5 0 0 1-5 5h-2a5 5 0 0 1-5-5V9Z"/><path d="M16.5 10.5h1.25a2.75 2.75 0 0 1 0 5.5H16"/><path d="M8.5 3.5v2.5M12.5 3.5v2.5"/>
            @break
        @case('wifi')
            <path d="M2.75 9.25a13.5 13.5 0 0 1 18.5 0"/><path d="M5.75 12.5a9 9 0 0 1 12.5 0"/><path d="M8.75 15.75a4.5 4.5 0 0 1 6.5 0"/><path d="M12 19.25v.01"/>
            @break
        @case('ban')
            <circle cx="12" cy="12" r="8.75"/><path d="m5.8 5.8 12.4 12.4"/>
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('link')
            <path d="M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1.25 1.25"/><path d="M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1.25-1.25"/>
            @break
        @case('list')
            <path d="M9 6.5h11M9 12h11M9 17.5h11"/><path d="M4.5 6.5h.01M4.5 12h.01M4.5 17.5h.01" stroke-width="2.5"/>
            @break
        {{-- Ikon menu panel admin (dashboard, kode promo, diskon tamu berulang, ulasan, harga, staf, log aktivitas). --}}
        @case('dashboard')
            <rect x="3.75" y="3.75" width="7" height="9" rx="1.5"/><rect x="13.25" y="3.75" width="7" height="5" rx="1.5"/><rect x="13.25" y="11.25" width="7" height="9" rx="1.5"/><rect x="3.75" y="15.25" width="7" height="5" rx="1.5"/>
            @break
        @case('ticket')
            <path d="M3.75 7.25a1.5 1.5 0 0 1 1.5-1.5h13.5a1.5 1.5 0 0 1 1.5 1.5v2.5a2.25 2.25 0 0 0 0 4.5v2.5a1.5 1.5 0 0 1-1.5 1.5H5.25a1.5 1.5 0 0 1-1.5-1.5v-2.5a2.25 2.25 0 0 0 0-4.5Z"/><path d="M14.5 5.75v1.5M14.5 11.25v1.5M14.5 16.75v1.5"/>
            @break
        @case('award')
            <circle cx="12" cy="9.25" r="5.5"/><path d="m8.6 13.6-1.35 6.9L12 18l4.75 2.5-1.35-6.9"/>
            @break
        @case('star-outline')
            <path d="M12 4.08l2.55 5.15 5.69.83-4.12 4.01.97 5.67L12 17.06l-5.09 2.68.97-5.67-4.11-4.01 5.68-.83z"/>
            @break
        @case('banknote')
            <rect x="3" y="6.25" width="18" height="11.5" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6.5 12h.01M17.5 12h.01" stroke-width="2.5"/>
            @break
        @case('id-badge')
            <rect x="3.75" y="5.25" width="16.5" height="13.5" rx="2"/><circle cx="9" cy="10.75" r="2"/><path d="M6 15.75c.45-1.35 1.6-2.25 3-2.25s2.55.9 3 2.25"/><path d="M14.25 10h3M14.25 13.5h3"/>
            @break
        @case('history')
            <path d="M3.75 12a8.25 8.25 0 1 0 2.42-5.83L3.75 8.25"/><path d="M3.75 4.75v3.5h3.5"/><path d="M12 7.75v4.5l3 1.75"/>
            @break
        @case('whatsapp')
            <path fill="currentColor" stroke="none" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1-.2.2-.6.8-.8 1-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.3-.4.2-.4.7-1.3.1-.2 0-.3 0-.5l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.5.1-.7.3-.2.3-.9.9-.9 2.2s1 2.5 1.1 2.7c.1.2 1.9 2.9 4.6 4 .6.3 1.1.4 1.5.5.6.2 1.2.2 1.7.1.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/>
            @break
    @endswitch
</svg>
