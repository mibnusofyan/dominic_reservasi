@props(['title' => 'Panel Admin'])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $title }} — Panel Admin</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-900 antialiased">
    <div class="flex min-h-screen">
        <aside class="hidden w-60 shrink-0 flex-col bg-slate-900 text-slate-200 md:flex">
            <div class="px-5 py-5 text-base font-semibold text-white">Panel Admin</div>

            <nav class="flex-1 space-y-1 px-3 text-sm">
                <a href="{{ route('admin.dashboard') }}"
                   @class([
                       'block rounded-md px-3 py-2',
                       'bg-slate-800 text-white' => request()->routeIs('admin.dashboard'),
                       'hover:bg-slate-800' => ! request()->routeIs('admin.dashboard'),
                   ])>
                    Dashboard
                </a>
            </nav>
        </aside>

        <div class="flex min-w-0 flex-1 flex-col">
            <header class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 bg-white px-6 py-3">
                <form method="POST" action="{{ route('admin.active-hotel.update') }}" class="flex items-center gap-2 text-sm">
                    @csrf
                    @method('PUT')
                    <label for="active-hotel" class="text-slate-500">Hotel</label>

                    @if ($adminHotels->isEmpty())
                        <span class="font-medium text-amber-700">Belum ada hotel yang ditugaskan</span>
                    @else
                        <select id="active-hotel" name="hotel_id" onchange="this.form.submit()"
                                class="rounded-md border border-slate-300 bg-white px-2 py-1.5 font-medium">
                            @foreach ($adminHotels as $hotel)
                                <option value="{{ $hotel->id }}" @selected($adminActiveHotel?->is($hotel))>{{ $hotel->name }}</option>
                            @endforeach
                        </select>
                        <noscript><button type="submit" class="rounded-md border border-slate-300 px-2 py-1.5">Ganti</button></noscript>
                    @endif
                </form>

                <div class="flex items-center gap-4 text-sm">
                    <span class="text-slate-600">{{ $adminStaff->fullName() }}</span>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button type="submit" class="rounded-md border border-slate-300 px-3 py-1.5 hover:bg-slate-50">Keluar</button>
                    </form>
                </div>
            </header>

            <main class="flex-1 p-6">
                <h1 class="text-xl font-semibold">{{ $title }}</h1>

                <div class="mt-5">
                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>
</body>
</html>
