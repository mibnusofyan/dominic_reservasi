{{--
    Tata letak halaman untuk booking aplikasi mobile (docs/mobile/KONTRAK-API.md §5.4). Berdiri sendiri seperti halaman
    error: tanpa hotel dari host dan tanpa Vite, dengan gaya di berkas statis public/css/mobile.css, supaya berlaku di
    host mana pun.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') — {{ config('app.name') }}</title>
    <link rel="icon" type="image/png" sizes="192x192" href="/favicon-group.png">
    <link rel="stylesheet" href="/css/mobile.css">
</head>
<body>
    <header>
        <p class="brand">{{ config('app.name') }}</p>
    </header>
    <main>
        @yield('content')
    </main>
</body>
</html>
