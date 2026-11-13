<x-layouts.admin-guest title="Password baru">
    <p class="mt-1 text-sm text-slate-500">Minimal 10 karakter.</p>

    <form method="POST" action="{{ route('admin.password.update') }}" class="mt-6 space-y-4">
        @csrf
        <input type="hidden" name="token" value="{{ $token }}">

        <x-admin.field name="email" label="Email" type="email" :value="$email" required autocomplete="username" />
        <x-admin.field name="password" label="Password baru" type="password" required autofocus autocomplete="new-password" />
        <x-admin.field name="password_confirmation" label="Ulangi password baru" type="password" required autocomplete="new-password" />

        <button type="submit" class="w-full rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
            Simpan password
        </button>
    </form>
</x-layouts.admin-guest>
