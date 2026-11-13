<x-layouts.admin title="Dashboard">
    <div class="rounded-lg border border-slate-200 bg-white p-6 text-sm text-slate-600">
        @if ($adminActiveHotel)
            Anda sedang mengelola <span class="font-medium text-slate-900">{{ $adminActiveHotel->name }}</span>.
            Modul panel admin ditambahkan di fase berikutnya.
        @else
            Akun Anda belum ditugaskan ke hotel mana pun. Hubungi super admin.
        @endif
    </div>
</x-layouts.admin>
