<x-layouts.admin-guest title="Masuk">
    <p class="mt-1 text-sm text-slate-500">Masuk dengan akun staf Anda.</p>

    <form method="POST" action="{{ route('admin.login.store') }}" class="mt-6 space-y-4">
        @csrf

        <x-admin.field name="email" label="Email" type="email" required autofocus autocomplete="username" />
        <x-admin.field name="password" label="Password" type="password" required autocomplete="current-password" />

        <div class="flex items-center justify-between text-sm">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="remember" value="1" class="rounded border-slate-300">
                Ingat saya
            </label>
            <a href="{{ route('admin.password.request') }}" class="text-slate-600 underline hover:text-slate-900">Lupa password?</a>
        </div>

        <button type="submit" class="w-full rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
            Masuk
        </button>
    </form>
</x-layouts.admin-guest>
