@php
    use App\Domain\Staff\Staff;
    use App\Http\Admin\Controllers\PaymentSettingsController;
    use App\Support\Money;

    $label = fn ($account): string => $account->hotel_id === null ? 'semua hotel' : ($account->hotel?->name ?? 'hotel #'.$account->hotel_id);
    $checkNote = 'Sebelum disimpan, kredensial dicoba ke Doku, dan kredensial yang ditolak tidak disimpan.'
        .($checksSandbox ? ' Di lingkungan ini kredensial dicoba ke sandbox Doku, jadi kredensial produksi akan ditolak.' : '');
@endphp

{{-- Akun Doku (matriks fitur E-23, C-12), hanya untuk super admin: biaya admin dan batas bayar, kredensial, dan akun khusus
     hotel. Kredensial tersimpan tidak pernah ditampilkan di sini; isian secret key tidak pernah diisi ulang. --}}
<x-layouts.admin title="Pembayaran">
    <p class="max-w-3xl text-sm text-slate-600">
        Biaya admin dan batas bayar untuk pembayaran lewat Doku. Biaya admin ditambahkan ke tagihan tamu. Batas bayar juga lamanya kamar
        ditahan untuk booking yang menunggu bayar; setelah itu booking kedaluwarsa dan kamarnya bisa dipesan lagi. Perubahan berlaku
        untuk booking baru, karena booking yang sudah ada menyimpan biaya dan batas bayarnya sendiri.
    </p>

    @if ($accounts->isEmpty())
        <p role="status" class="mt-4 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            Belum ada akun Doku, jadi checkout memakai biaya admin Rp0 dan batas bayar {{ $defaultDueMinutes }} menit. Tambahkan akun untuk
            semua hotel di bawah.
        </p>
    @endif

    @foreach ($accounts as $account)
        @php
            $bag = $errors->getBag('account-'.$account->id);
            $mine = old('form') === 'account-'.$account->id;
            $value = fn (string $field): mixed => $mine ? old($field) : $account->{$field};
            $id = fn (string $field): string => 'akun-'.$account->id.'-'.$field;
            $describedBy = fn (string $field): string => trim($id($field).'-hint '.($bag->has($field) ? $id($field).'-error' : ''));
            $credentialBag = $errors->getBag('credentials-'.$account->id);
            $credentialsMine = old('form') === 'credentials-'.$account->id;
            $statusBag = $errors->getBag('status-'.$account->id);
            $lastCredentials = $lastCredentialChanges[$account->id] ?? null;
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

            <div class="mt-6 border-t border-slate-100 pt-4">
                <h3 class="font-semibold text-slate-900">Kredensial Doku</h3>
                <p class="mt-1 text-slate-600">
                    Client ID dan secret key tersimpan terenkripsi dan tidak ditampilkan di sini; keduanya hanya bisa diganti.
                    @if ($lastCredentials !== null)
                        Terakhir diatur {{ $lastCredentials->created_at?->translatedFormat('j F Y, H:i') }} oleh {{ $lastCredentials->causer instanceof Staff ? $lastCredentials->causer->fullName() : 'staf' }}.
                    @else
                        Belum pernah diganti dari panel ini.
                    @endif
                </p>
                <form method="POST" action="{{ route('admin.payment-settings.credentials', ['account' => $account->id]) }}" novalidate class="mt-3 space-y-4">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="form" value="credentials-{{ $account->id }}">
                    @include('admin.payment-settings.credential-fields', [
                        'prefix' => 'akun-'.$account->id,
                        'fieldBag' => $credentialBag,
                        'clientId' => $credentialsMine ? old('client_id') : '',
                        'hint' => $checkNote.' Tagihan yang masih menunggu juga ditanyakan dengan kredensial ini, jadi pakai kredensial dari akun Doku yang sama.',
                    ])
                    <button type="submit" class="admin-btn-secondary">Ganti kredensial</button>
                </form>
            </div>

            @if ($account->hotel_id !== null)
                <div class="mt-6 border-t border-slate-100 pt-4">
                    @if ($statusBag->has('active'))
                        <p class="mb-2 text-sm text-red-700">{{ $statusBag->first('active') }}</p>
                    @endif
                    @if ($account->is_active)
                        <details>
                            <summary class="cursor-pointer text-sm font-medium text-red-700">Nonaktifkan akun ini</summary>
                            <p class="mt-2 text-slate-600">
                                {{ $label($account) }} lalu memakai akun untuk semua hotel. Tagihan yang sudah dibuat tetap ditanyakan dengan akun ini.
                            </p>
                            <form method="POST" action="{{ route('admin.payment-settings.status', ['account' => $account->id]) }}" class="mt-2">
                                @csrf
                                @method('PUT')
                                <input type="hidden" name="active" value="0">
                                <button type="submit" class="admin-btn-danger">Ya, nonaktifkan</button>
                            </form>
                        </details>
                    @else
                        <form method="POST" action="{{ route('admin.payment-settings.status', ['account' => $account->id]) }}">
                            @csrf
                            @method('PUT')
                            <input type="hidden" name="active" value="1">
                            <button type="submit" class="admin-btn-secondary">Aktifkan lagi</button>
                        </form>
                    @endif
                </div>
            @endif
        </x-admin.card>
    @endforeach

    @php
        $newBag = $errors->getBag('new-account');
        $newMine = old('form') === 'new-account';
        $newValue = fn (string $field, mixed $default): mixed => $newMine ? old($field) : $default;
        $groupAccount = $accounts->firstWhere('hotel_id', null);
        $newDescribedBy = fn (string $field): string => trim('akun-baru-'.$field.'-hint '.($newBag->has($field) ? 'akun-baru-'.$field.'-error' : ''));
    @endphp
    <x-admin.card title="Tambah akun Doku" id="akun-baru" class="mt-4">
        @if ($hasGroupAccount && $hotelsWithoutAccount->isEmpty())
            <p>Semua hotel sudah punya akun Doku sendiri.</p>
        @else
            <p class="text-slate-600">
                Akun khusus hotel dipakai lebih dulu untuk hotelnya, dengan kredensial, biaya admin, dan batas bayarnya sendiri. Hotel yang
                sudah punya akun mengganti kredensialnya di kartu akunnya.
            </p>
            <form method="POST" action="{{ route('admin.payment-settings.store') }}" novalidate class="mt-4 space-y-4">
                @csrf
                <input type="hidden" name="form" value="new-account">
                <div class="sm:max-w-xl">
                    <label for="akun-baru-hotel_id" class="block text-sm font-medium text-slate-800">Untuk</label>
                    <select id="akun-baru-hotel_id" name="hotel_id" class="admin-input mt-1" aria-describedby="{{ $newDescribedBy('hotel_id') }}"
                            @if ($newBag->has('hotel_id')) aria-invalid="true" @endif>
                        @unless ($hasGroupAccount)
                            <option value="" @selected($newMine && old('hotel_id') === null)>Semua hotel</option>
                        @endunless
                        @foreach ($hotelsWithoutAccount as $hotel)
                            <option value="{{ $hotel->id }}" @selected($newMine && (string) old('hotel_id') === (string) $hotel->id)>
                                {{ $hotel->name }}{{ $hotel->is_active ? '' : ' (nonaktif)' }}
                            </option>
                        @endforeach
                    </select>
                    <p id="akun-baru-hotel_id-hint" class="mt-1 text-xs text-slate-500">Hanya hotel yang belum punya akun Doku.</p>
                    @if ($newBag->has('hotel_id'))
                        <p id="akun-baru-hotel_id-error" class="mt-1 text-sm text-red-700">{{ $newBag->first('hotel_id') }}</p>
                    @endif
                </div>
                @include('admin.payment-settings.credential-fields', [
                    'prefix' => 'akun-baru',
                    'fieldBag' => $newBag,
                    'clientId' => $newMine ? old('client_id') : '',
                    'hint' => $checkNote,
                ])
                <div class="grid gap-4 sm:max-w-xl sm:grid-cols-2">
                    <div>
                        <label for="akun-baru-fee" class="block text-sm font-medium text-slate-800">Biaya admin (rupiah)</label>
                        <input id="akun-baru-fee" name="fee" type="text" inputmode="numeric" required autocomplete="off" class="admin-input mt-1"
                               value="{{ $newValue('fee', $groupAccount?->fee ?? 0) }}" aria-describedby="{{ $newDescribedBy('fee') }}"
                               @if ($newBag->has('fee')) aria-invalid="true" @endif>
                        <p id="akun-baru-fee-hint" class="mt-1 text-xs text-slate-500">
                            Rp0 sampai {{ Money::rupiah(PaymentSettingsController::MAX_FEE) }}.
                        </p>
                        @if ($newBag->has('fee'))
                            <p id="akun-baru-fee-error" class="mt-1 text-sm text-red-700">{{ $newBag->first('fee') }}</p>
                        @endif
                    </div>
                    <div>
                        <label for="akun-baru-due_minutes" class="block text-sm font-medium text-slate-800">Batas bayar (menit)</label>
                        <input id="akun-baru-due_minutes" name="due_minutes" type="text" inputmode="numeric" required autocomplete="off" class="admin-input mt-1"
                               value="{{ $newValue('due_minutes', $groupAccount?->due_minutes ?? $defaultDueMinutes) }}" aria-describedby="{{ $newDescribedBy('due_minutes') }}"
                               @if ($newBag->has('due_minutes')) aria-invalid="true" @endif>
                        <p id="akun-baru-due_minutes-hint" class="mt-1 text-xs text-slate-500">
                            {{ PaymentSettingsController::MIN_DUE_MINUTES }} sampai {{ number_format(PaymentSettingsController::MAX_DUE_MINUTES, 0, ',', '.') }} menit.
                        </p>
                        @if ($newBag->has('due_minutes'))
                            <p id="akun-baru-due_minutes-error" class="mt-1 text-sm text-red-700">{{ $newBag->first('due_minutes') }}</p>
                        @endif
                    </div>
                </div>
                <button type="submit" class="admin-btn">Tambah akun</button>
            </form>
        @endif
    </x-admin.card>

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
