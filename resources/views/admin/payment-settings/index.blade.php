@php
    use App\Domain\Staff\Staff;
    use App\Http\Admin\Controllers\PaymentSettingsController;
    use App\Support\Money;

    $label = fn ($account): string => $account->hotel_id === null ? 'semua hotel' : ($account->hotel?->name ?? 'hotel #'.$account->hotel_id);
@endphp

{{-- Biaya admin dan batas bayar akun Doku (matriks fitur E-23, C-12), hanya untuk super admin. Kredensial akun tidak pernah
     ditampilkan di sini. --}}
<x-layouts.admin title="Pembayaran">
    <p class="max-w-3xl text-sm text-slate-600">
        Biaya admin dan batas bayar untuk pembayaran lewat Doku. Biaya admin ditambahkan ke tagihan tamu. Batas bayar juga lamanya kamar
        ditahan untuk booking yang menunggu bayar; setelah itu booking kedaluwarsa dan kamarnya bisa dipesan lagi. Perubahan berlaku
        untuk booking baru, karena booking yang sudah ada menyimpan biaya dan batas bayarnya sendiri.
    </p>

    @if ($accounts->isEmpty())
        <p role="status" class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Belum ada akun Doku, jadi checkout memakai biaya admin Rp0 dan batas bayar {{ $defaultDueMinutes }} menit. Akun Doku dipasang
            bersama sambungan Doku.
        </p>
    @endif

    @foreach ($accounts as $account)
        @php
            $bag = $errors->getBag('account-'.$account->id);
            $mine = old('form') === 'account-'.$account->id;
            $value = fn (string $field): mixed => $mine ? old($field) : $account->{$field};
            $id = fn (string $field): string => 'akun-'.$account->id.'-'.$field;
            $describedBy = fn (string $field): string => trim($id($field).'-hint '.($bag->has($field) ? $id($field).'-error' : ''));
        @endphp
        <x-admin.card :title="'Akun Doku untuk '.$label($account)" :id="'akun-'.$account->id" class="mt-4">
            <p class="text-slate-600">
                @if ($account->hotel_id === null)
                    Dipakai semua hotel yang tidak punya akun khusus.
                @else
                    Dipakai lebih dulu untuk {{ $label($account) }}, menggantikan akun untuk semua hotel.
                @endif
                @if ($account->is_active)
                    <x-admin.badge tone="green" class="ml-1">Aktif</x-admin.badge>
                @else
                    <x-admin.badge class="ml-1">Nonaktif</x-admin.badge>
                    Akun nonaktif tidak dipakai checkout.
                @endif
            </p>
            <p class="mt-2 text-slate-600">
                Client ID dan secret key tersimpan terenkripsi dan tidak ditampilkan di sini. Penggantiannya diatur bersama sambungan Doku.
            </p>

            <form method="POST" action="{{ route('admin.payment-settings.update', ['account' => $account->id]) }}" novalidate class="mt-4 space-y-4">
                @csrf
                @method('PUT')
                <input type="hidden" name="form" value="account-{{ $account->id }}">
                <div class="grid gap-4 sm:max-w-xl sm:grid-cols-2">
                    <div>
                        <label for="{{ $id('fee') }}" class="block text-sm font-medium text-slate-800">Biaya admin (rupiah)</label>
                        <input id="{{ $id('fee') }}" name="fee" type="text" inputmode="numeric" required autocomplete="off" class="admin-input mt-1"
                               value="{{ $value('fee') }}" aria-describedby="{{ $describedBy('fee') }}" @if ($bag->has('fee')) aria-invalid="true" @endif>
                        <p id="{{ $id('fee') }}-hint" class="mt-1 text-xs text-slate-500">
                            Rp0 sampai {{ Money::rupiah(PaymentSettingsController::MAX_FEE) }}. Isi 0 bila tanpa biaya.
                        </p>
                        @if ($bag->has('fee'))
                            <p id="{{ $id('fee') }}-error" class="mt-1 text-sm text-red-700">{{ $bag->first('fee') }}</p>
                        @endif
                    </div>
                    <div>
                        <label for="{{ $id('due_minutes') }}" class="block text-sm font-medium text-slate-800">Batas bayar (menit)</label>
                        <input id="{{ $id('due_minutes') }}" name="due_minutes" type="text" inputmode="numeric" required autocomplete="off" class="admin-input mt-1"
                               value="{{ $value('due_minutes') }}" aria-describedby="{{ $describedBy('due_minutes') }}" @if ($bag->has('due_minutes')) aria-invalid="true" @endif>
                        <p id="{{ $id('due_minutes') }}-hint" class="mt-1 text-xs text-slate-500">
                            {{ PaymentSettingsController::MIN_DUE_MINUTES }} sampai {{ number_format(PaymentSettingsController::MAX_DUE_MINUTES, 0, ',', '.') }} menit (24 jam).
                        </p>
                        @if ($bag->has('due_minutes'))
                            <p id="{{ $id('due_minutes') }}-error" class="mt-1 text-sm text-red-700">{{ $bag->first('due_minutes') }}</p>
                        @endif
                    </div>
                </div>
                <button type="submit" class="admin-btn">Simpan pengaturan</button>
            </form>
        </x-admin.card>
    @endforeach

    <x-admin.card title="Riwayat perubahan" class="mt-4">
        @if ($history->isEmpty())
            <p>Belum ada perubahan yang tercatat.</p>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($history as $entry)
                    @php
                        $changes = $entry->getProperty('changes');
                        $entryAccount = $accounts->firstWhere('id', $entry->subject_id);
                    @endphp
                    <li class="py-2 first:pt-0">
                        <div class="text-slate-900">{{ $entry->description }}{{ $entryAccount !== null ? ', akun '.$label($entryAccount) : '' }}</div>
                        @if (is_array($changes) && $changes !== [])
                            <ul class="mt-1 list-disc pl-5 text-slate-700">
                                @foreach ($changes as $change)
                                    <li>{{ $change }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <div class="mt-0.5 text-xs text-slate-500">
                            {{ $entry->created_at?->translatedFormat('j F Y, H:i') }}
                            · {{ $entry->causer instanceof Staff ? $entry->causer->fullName() : 'Staf' }}
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-admin.card>
</x-layouts.admin>
