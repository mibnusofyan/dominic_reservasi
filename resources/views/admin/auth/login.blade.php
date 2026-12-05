<x-layouts.admin-guest title="Masuk">
    <p class="leading-relaxed text-ink-soft">Masuk dengan akun staf Anda.</p>

    <form method="POST" action="{{ route('admin.login.store') }}" class="mt-6 space-y-5">
        @csrf

        <x-admin.field name="email" label="Email" type="email" required autofocus autocomplete="username" />
        <x-admin.field name="password" label="Password" type="password" required autocomplete="current-password" />

        <div class="flex items-center justify-between gap-4 text-sm">
            <label class="flex cursor-pointer items-center gap-2.5 text-ink-soft">
                <input type="checkbox" name="remember" value="1" class="size-4 rounded">
                Ingat saya
            </label>
            <a href="{{ route('admin.password.request') }}" class="admin-link">Lupa password?</a>
        </div>

        <button type="submit" class="btn-brand btn-block rounded-lg py-3.5 text-base">
            Masuk
        </button>
    </form>
</x-layouts.admin-guest>
