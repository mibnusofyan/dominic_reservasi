{{--
    Tata letak halaman error. Sengaja berdiri sendiri: halaman error bisa muncul sebelum hotel
    ditentukan atau saat database tidak terjangkau, jadi tidak boleh bergantung pada keduanya.
--}}
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') — {{ config('app.name') }}</title>
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
               font-family: ui-sans-serif, system-ui, sans-serif; background: #fafaf9; color: #1c1917; }
        main { max-width: 28rem; padding: 2rem 1.5rem; text-align: center; }
        .code { font-size: .875rem; letter-spacing: .08em; color: #78716c; }
        h1 { font-size: 1.5rem; margin: .5rem 0 .75rem; }
        p { line-height: 1.6; color: #44403c; margin: 0 0 1.5rem; }
        a { display: inline-block; padding: .6rem 1.1rem; border-radius: .375rem; background: #1c1917;
            color: #fff; text-decoration: none; font-size: .9rem; }
        a:hover, a:focus-visible { background: #44403c; }
    </style>
</head>
<body>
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
