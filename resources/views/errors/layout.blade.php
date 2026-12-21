{{--
    Tata letak halaman error. Sengaja berdiri sendiri: halaman error bisa muncul sebelum hotel
    ditentukan atau saat database tidak terjangkau, jadi tidak boleh bergantung pada keduanya.
    Gayanya di berkas statis public/css/errors.css, dengan alamat relatif ke akar situs, supaya berlaku
    di host mana pun, termasuk halaman pemeliharaan yang dirender lebih dulu (artisan down --render).
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" sizes="192x192" href="/favicon-group.png">
    <link rel="stylesheet" href="/css/errors.css">
</head>
<body>
    {{-- Nama grup sebagai teks, bukan tautan: halaman 503 sengaja tidak menawarkan jalan ke beranda. --}}
    <header>
        <p class="brand">{{ config('app.name') }}</p>
    </header>
    <main>
        <div class="code">@yield('code')</div>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        @hasSection('action')
            @yield('action')
        @else
            <a href="{{ url('/') }}">Kembali ke beranda</a>
        @endif
    </main>
</body>
</html>
