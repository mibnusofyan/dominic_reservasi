<x-layouts.admin-guest title="Atur password">
    <p class="leading-relaxed text-ink-soft">
        Masukkan email staf Anda. Kami kirimkan tautan untuk mengatur password baru.
    </p>

    <form method="POST" action="{{ route('admin.password.email') }}" class="mt-6 space-y-5">
        @csrf

        <x-admin.field name="email" label="Email" type="email" required autofocus autocomplete="username" />

        <button type="submit" class="btn-brand btn-block rounded-lg py-3.5 text-base">
            Kirim tautan
        </button>
    </form>

    <p class="mt-8 border-t border-line-soft pt-6 text-center text-sm">
        <a href="{{ route('admin.login') }}" class="admin-link">Kembali ke halaman masuk</a>
    </p>
</x-layouts.admin-guest>
