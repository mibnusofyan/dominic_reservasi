<x-layouts.admin-guest title="Password baru">
    <p class="leading-relaxed text-ink-soft">Minimal 10 karakter.</p>

    <form method="POST" action="{{ route('admin.password.update') }}" class="mt-6 space-y-5">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-admin.field name="email" label="Email" type="email" :value="$email" required autocomplete="username" />
        <x-admin.field name="password" label="Password baru" type="password" required autofocus autocomplete="new-password" />
        <x-admin.field name="password_confirmation" label="Ulangi password baru" type="password" required autocomplete="new-password" />

        <button type="submit" class="btn-brand btn-block rounded-lg py-3.5 text-base">
            Simpan password
        </button>
    </form>
</x-layouts.admin-guest>
