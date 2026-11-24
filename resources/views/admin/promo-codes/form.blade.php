@php
    use App\Domain\Promotion\PromoCodeState;
    use App\Domain\Promotion\PromoDiscountType;
    use App\Http\Admin\Controllers\PromoCodeController;
    use App\Http\Admin\StatusBadge;
    use App\Support\Money;

    $editing = $code->exists;
    // Setelah validasi gagal, pilihan dan kotak centang mengikuti isian yang dikirim, termasuk yang tidak dicentang.
    $fromOld = session()->hasOldInput();
    $type = $fromOld ? old('discount_type') : $code->discount_type?->value;
    $active = $fromOld ? (bool) old('is_active') : (bool) $code->is_active;
    $scope = $fromOld ? old('scope', 'hotel') : ($editing && $code->hotel_id === null ? 'all' : 'hotel');
    $describedBy = fn (string $field): string => trim($field.'-hint '.($errors->has($field) ? $field.'-error' : ''));
    $dl = 'grid grid-cols-1 gap-x-4 gap-y-1 sm:grid-cols-[11rem_1fr] sm:gap-y-2';
    $dt = 'text-slate-500';
    $cell = 'px-3 py-2';
@endphp

{{-- Tambah, ubah, atau lihat kode promo, beserta pemakaiannya (matriks fitur E-17). --}}
<x-layouts.admin :title="$editing ? 'Kode promo '.$code->code : 'Tambah kode promo'">
    <a href="{{ route('admin.promo-codes.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> Kode promo</a>
    <div class="mt-3 flex flex-wrap items-center gap-3">
        <h2 class="text-lg font-semibold text-slate-900">{{ $editing ? $code->code : 'Kode promo baru' }}</h2>
        @if ($editing)
            @php([$label, $tone] = StatusBadge::promoCode(PromoCodeState::of($code, $uses, today())))
            <x-admin.badge :tone="$tone">{{ $label }}</x-admin.badge>
        @endif
    </div>

    @if ($canEdit)
        <form id="promo-form" method="POST" novalidate
              action="{{ $editing ? route('admin.promo-codes.update', ['promoCode' => $code->id]) : route('admin.promo-codes.store') }}"
              class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5">
            @csrf
            @if ($editing)
                @method('PUT')
            @endif

            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.form-field label="Kode" for="code"
                                    :hint="$used ? 'Sudah dipakai booking, jadi tidak bisa diganti.' : 'Huruf, angka, dan tanda hubung. Tamu boleh mengetiknya dengan huruf kecil.'">
                    <input id="code" name="code" type="text" maxlength="30" required autocomplete="off" class="admin-input font-mono uppercase"
                           value="{{ old('code', $code->code) }}" aria-describedby="{{ $describedBy('code') }}"
                           @if ($used) readonly @endif @if ($errors->has('code')) aria-invalid="true" @endif>
                </x-admin.form-field>

                @if ($canManageAll)
                    <x-admin.form-field label="Berlaku di" for="scope" hint="Kode untuk semua hotel hanya bisa diubah super admin.">
                        <select id="scope" name="scope" class="admin-input" aria-describedby="{{ $describedBy('scope') }}">
                            <option value="hotel" @selected($scope === 'hotel')>{{ $adminActiveHotel?->name }}</option>
                            <option value="all" @selected($scope === 'all')>Semua hotel</option>
                        </select>
                    </x-admin.form-field>
                @else
                    <div>
                        <p class="text-sm font-medium text-slate-800">Berlaku di</p>
                        <p class="mt-2 text-sm text-slate-700">{{ $adminActiveHotel?->name }}</p>
                    </div>
                @endif
            </div>

            <x-admin.form-field label="Keterangan" for="description" hint="Tidak wajib. Hanya terlihat oleh staf.">
                <input id="description" name="description" type="text" maxlength="{{ PromoCodeController::MAX_DESCRIPTION }}" class="admin-input"
                       value="{{ old('description', $code->description) }}" aria-describedby="{{ $describedBy('description') }}"
                       @if ($errors->has('description')) aria-invalid="true" @endif>
            </x-admin.form-field>

            <fieldset>
                <legend class="text-sm font-medium text-slate-800">Jenis potongan</legend>
                <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2 text-sm">
                    <label class="flex items-center gap-2">
                        <input type="radio" name="discount_type" value="{{ PromoDiscountType::Fixed->value }}" @checked($type === PromoDiscountType::Fixed->value)>
                        Nominal (rupiah)
                    </label>
                    <label class="flex items-center gap-2">
                        <input type="radio" name="discount_type" value="{{ PromoDiscountType::Percent->value }}" @checked($type === PromoDiscountType::Percent->value)>
                        Persen dari subtotal
                    </label>
                </div>
                @error('discount_type')
                    <p id="discount_type-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </fieldset>

            <div class="grid gap-5 sm:grid-cols-3">
                <x-admin.form-field label="Potongan" for="discount_value" hint="Rupiah untuk potongan nominal; 1 sampai 99 untuk persen.">
                    <input id="discount_value" name="discount_value" type="text" inputmode="numeric" required class="admin-input"
                           value="{{ old('discount_value', $code->discount_value) }}" aria-describedby="{{ $describedBy('discount_value') }}"
                           @if ($errors->has('discount_value')) aria-invalid="true" @endif>
                </x-admin.form-field>
                <x-admin.form-field label="Batas potongan" for="max_discount" hint="Hanya untuk persen. Kosongkan bila tanpa batas.">
                    <input id="max_discount" name="max_discount" type="text" inputmode="numeric" class="admin-input"
                           value="{{ old('max_discount', $code->max_discount) }}" aria-describedby="{{ $describedBy('max_discount') }}"
                           @if ($errors->has('max_discount')) aria-invalid="true" @endif>
                </x-admin.form-field>
                <x-admin.form-field label="Minimal transaksi" for="min_spend" hint="Dari subtotal kamar dan extrabed. Tidak wajib.">
                    <input id="min_spend" name="min_spend" type="text" inputmode="numeric" class="admin-input"
                           value="{{ old('min_spend', $code->min_spend) }}" aria-describedby="{{ $describedBy('min_spend') }}"
                           @if ($errors->has('min_spend')) aria-invalid="true" @endif>
                </x-admin.form-field>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.form-field label="Mulai berlaku" for="starts_on">
                    <input id="starts_on" name="starts_on" type="date" required class="admin-input"
                           value="{{ old('starts_on', $code->starts_on?->toDateString()) }}"
                           @if ($errors->has('starts_on')) aria-invalid="true" aria-describedby="starts_on-error" @endif>
                </x-admin.form-field>
                <x-admin.form-field label="Berakhir" for="ends_on" hint="Kode masih berlaku pada tanggal ini.">
                    <input id="ends_on" name="ends_on" type="date" required class="admin-input"
                           value="{{ old('ends_on', $code->ends_on?->toDateString()) }}" aria-describedby="{{ $describedBy('ends_on') }}"
                           @if ($errors->has('ends_on')) aria-invalid="true" @endif>
                </x-admin.form-field>
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.form-field label="Kuota" for="quota" hint="Jumlah booking yang boleh memakai kode ini. Kosongkan bila tanpa batas.">
                    <input id="quota" name="quota" type="text" inputmode="numeric" class="admin-input"
                           value="{{ old('quota', $code->quota) }}" aria-describedby="{{ $describedBy('quota') }}"
                           @if ($errors->has('quota')) aria-invalid="true" @endif>
                </x-admin.form-field>
                <x-admin.form-field label="Batas per member" for="per_member_limit" hint="Berapa kali satu member boleh memakai kode ini.">
                    <input id="per_member_limit" name="per_member_limit" type="text" inputmode="numeric" required class="admin-input"
                           value="{{ old('per_member_limit', $code->per_member_limit) }}" aria-describedby="{{ $describedBy('per_member_limit') }}"
                           @if ($errors->has('per_member_limit')) aria-invalid="true" @endif>
                </x-admin.form-field>
            </div>

            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="is_active" value="1" class="mt-0.5" @checked($active)>
                <span>
                    Aktif
                    <span class="block text-xs text-slate-500">Kode nonaktif ditolak saat checkout, sama seperti kode yang tidak ada.</span>
                </span>
            </label>

            <div class="flex flex-wrap items-center gap-3">
                <button type="submit" class="admin-btn">{{ $editing ? 'Simpan kode promo' : 'Tambah kode promo' }}</button>
                <a href="{{ route('admin.promo-codes.index') }}" class="admin-btn-secondary">Batal</a>
            </div>
        </form>
    @else
        <x-admin.card title="Rincian" class="mt-4">
            <p class="mb-3 text-slate-600">Kode ini berlaku di semua hotel, jadi hanya super admin yang bisa mengubahnya.</p>
            <dl class="{{ $dl }}">
                <dt class="{{ $dt }}">Potongan</dt>
                <dd>{{ $code->discountLabel() }}</dd>
                <dt class="{{ $dt }}">Minimal transaksi</dt>
                <dd>{{ $code->min_spend !== null ? Money::rupiah($code->min_spend) : '—' }}</dd>
                <dt class="{{ $dt }}">Masa berlaku</dt>
                <dd>{{ $code->starts_on->translatedFormat('j F Y') }} – {{ $code->ends_on->translatedFormat('j F Y') }}</dd>
                <dt class="{{ $dt }}">Kuota</dt>
                <dd>{{ $code->quota !== null ? number_format($code->quota, 0, ',', '.') : 'Tanpa batas' }}</dd>
                <dt class="{{ $dt }}">Batas per member</dt>
                <dd>{{ $code->per_member_limit }} kali</dd>
                <dt class="{{ $dt }}">Keterangan</dt>
                <dd>{{ $code->description ?? '—' }}</dd>
            </dl>
        </x-admin.card>
    @endif

    @if ($editing)
        <x-admin.card title="Pemakaian" id="pemakaian" class="mt-4">
            <p>
                Dipakai {{ number_format($uses, 0, ',', '.') }} kali oleh booking yang masih menunggu bayar atau lunas{{ $code->quota !== null ? ', dari kuota '.number_format($code->quota, 0, ',', '.') : '' }}.
                Booking yang kedaluwarsa, gagal, atau dibatalkan mengembalikan kuotanya.
            </p>

            @if ($bookings->isEmpty())
                <p class="mt-3 text-slate-600">Belum ada booking di hotel ini yang memakai kode ini.</p>
            @else
                <div class="mt-3 overflow-x-auto">
                    <table class="min-w-full text-sm">
                        <caption class="sr-only">Booking di {{ $adminActiveHotel?->name }} yang memakai kode {{ $code->code }}</caption>
                        <thead class="text-left text-xs font-semibold tracking-wide text-slate-600 uppercase">
                            <tr class="border-b border-slate-200">
                                <th scope="col" class="{{ $cell }}">Booking</th>
                                <th scope="col" class="{{ $cell }}">Tamu</th>
                                <th scope="col" class="{{ $cell }}">Menginap</th>
                                <th scope="col" class="{{ $cell }}">Status</th>
                                <th scope="col" class="{{ $cell }} text-right">Potongan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 align-top">
                            @foreach ($bookings as $booking)
                                <tr>
                                    <td class="{{ $cell }} font-mono whitespace-nowrap">
                                        @if ($adminStaff->can('bookings.manage'))
                                            <a href="{{ route('admin.bookings.show', ['code' => $booking->code]) }}" class="admin-link">{{ $booking->code }}</a>
                                        @else
                                            {{ $booking->code }}
                                        @endif
                                    </td>
                                    <td class="{{ $cell }}">{{ $booking->guest_name }}</td>
                                    <td class="{{ $cell }} whitespace-nowrap">{{ $booking->check_in_date->translatedFormat('j M Y') }} – {{ $booking->check_out_date->translatedFormat('j M Y') }}</td>
                                    <td class="{{ $cell }}"><x-admin.booking-status :status="$booking->status" /></td>
                                    <td class="{{ $cell }} text-right whitespace-nowrap">{{ Money::rupiah((int) $booking->discounts->firstWhere('promo_code_id', $code->id)?->amount) }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="mt-4">{{ $bookings->links() }}</div>
            @endif
        </x-admin.card>

        @if ($canEdit)
            <x-admin.card title="Hapus kode promo" class="mt-4">
                @if ($used)
                    <p>Kode yang sudah dipakai booking tidak bisa dihapus, karena potongan booking merujuknya. Nonaktifkan saja supaya tidak bisa dipakai lagi.</p>
                @else
                    <p>Kode yang dihapus tidak bisa dipakai lagi saat checkout.</p>
                    <details class="mt-3">
                        <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus kode ini</summary>
                        <form id="promo-delete" method="POST" action="{{ route('admin.promo-codes.destroy', ['promoCode' => $code->id]) }}" class="mt-2">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="admin-btn-danger">Ya, hapus kode {{ $code->code }}</button>
                        </form>
                    </details>
                @endif
            </x-admin.card>
        @endif

        <x-admin.history :entries="$history" class="mt-4" empty="Belum ada perubahan yang tercatat untuk kode ini." />
    @endif
</x-layouts.admin>
