@props(['title'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} — Panel Admin</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="flex min-h-screen flex-col bg-soft text-ink antialiased">
    <header class="flex h-18 shrink-0 items-center gap-3 border-b border-line-soft bg-white px-6">
        <span class="flex size-9 items-center justify-center rounded-[0.625rem] bg-linear-to-br from-[#1766ff] via-brand-500 to-[#0846d4] text-[0.9375rem] font-extrabold text-white shadow-badge" aria-hidden="true">D</span>
        <p class="text-[0.9375rem] font-bold tracking-tight text-ink">Panel Admin <span class="font-normal text-muted">· {{ config('app.name') }}</span></p>
    </header>

    {{-- Kartu masuk seperti jendela masuk Airbnb: judul kecil di tengah kepala kartu, isi di bawah garis tipis. --}}
    <div class="flex flex-1 items-start justify-center px-4 py-10 sm:items-center sm:py-16">
        <main class="w-full max-w-[28rem] overflow-hidden rounded-card border border-line-soft bg-white shadow-card">
            <div class="border-b border-line-soft px-6 py-4.5 text-center">
                <h1 class="text-base leading-6 font-bold text-ink">{{ $title }}</h1>
            </div>

            <div class="p-6 sm:p-8">
                @if (session('status'))
                    <p role="status" class="mb-5 flex items-start gap-2.5 rounded-lg border border-success/25 bg-success-soft px-4 py-3 text-sm text-ink">
                        <x-site.icon name="check-circle" class="mt-0.5 size-4 shrink-0 text-success" :stroke="2" />
                        <span>{{ session('status') }}</span>
                    </p>
                @endif

                {{ $slot }}
            </div>
        </main>
    </div>
</body>
</html>
