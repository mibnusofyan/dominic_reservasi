<x-layouts.admin-guest title="Atur password">
    <p class="mt-1 text-sm text-slate-500">
        Masukkan email staf Anda. Kami kirimkan tautan untuk mengatur password baru.
    </p>

    <form method="POST" action="{{ route('admin.password.email') }}" class="mt-6 space-y-4">
        @csrf

        <x-admin.field name="email" label="Email" type="email" required autofocus autocomplete="username" />

        <button type="submit" class="w-full rounded-md bg-slate-900 px-4 py-2 text-sm font-medium text-white hover:bg-slate-800">
            Kirim tautan
        </button>
    </form>

    <p class="mt-5 text-sm">
        <a href="{{ route('admin.login') }}" class="text-slate-600 underline hover:text-slate-900">Kembali ke halaman masuk</a>
    </p>
</x-layouts.admin-guest>
