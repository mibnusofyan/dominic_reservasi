@php
    use App\Domain\Inventory\NightState;
    use App\Domain\Inventory\NightlyRates;
    use App\Http\Admin\ActivityEntry;
    use App\Http\Admin\Controllers\RateController;
    use App\Support\Money;

    $states = [
        NightState::NotSet->value => ['Belum diatur', 'border-slate-200 bg-slate-50 text-slate-500'],
        NightState::NotForSale->value => ['Tidak dijual', 'border-slate-200 bg-slate-100 text-slate-600'],
        NightState::SoldOut->value => ['Habis', 'border-danger/25 bg-danger-soft text-danger'],
        NightState::Open->value => ['Tersedia', 'border-success/25 bg-success-soft text-success'],
    ];
    $bulkOld = old('form') === 'bulk';
    $nightOld = old('form') === 'night';
    $bulkErrors = $errors->getBag('bulk');
    $monthKey = $month->format('Y-m');
    $unit = $extrabeds ? 'extrabed' : 'kamar';
    $tabs = [
        'Kamar' => [! $extrabeds, ['month' => $monthKey] + ($room !== null ? ['room' => $room->id] : [])],
        'Extrabed' => [$extrabeds, ['sheet' => RateController::EXTRABED, 'month' => $monthKey]],
    ];
@endphp

{{-- Kalender harga dan jatah per malam, untuk kamar dan extrabed hotel aktif (matriks fitur E-13, E-14, K-09). --}}
<x-layouts.admin title="Harga & jatah">
    <nav aria-label="Jenis tarif" class="mb-4 flex gap-2">
        @foreach ($tabs as $label => [$current, $params])
            <a href="{{ route('admin.rates.index', $params) }}" @if ($current) aria-current="page" @endif @class([
                'rounded-md px-3 py-1.5 text-sm font-medium',
                'bg-slate-900 text-white' => $current,
                'border border-slate-300 bg-white text-slate-700 hover:bg-slate-50' => ! $current,
            ])>{{ $label }}</a>
        @endforeach
    </nav>

    @if ($target === null)
        <x-admin.empty>Hotel ini belum punya kamar.</x-admin.empty>
    @else
        @php
            $here = $target + ['month' => $monthKey];
            // Kolom kosong sebelum tanggal 1, dengan minggu dimulai hari Senin.
            $offset = $month->dayOfWeekIso - 1;
        @endphp

        <form method="GET" action="{{ route('admin.rates.index') }}" class="flex flex-wrap items-end gap-3 rounded-lg border border-slate-200 bg-white p-4">
            @if ($extrabeds)
                <input type="hidden" name="sheet" value="{{ RateController::EXTRABED }}">
            @else
                <x-admin.filter-field label="Kamar" for="room" class="min-w-56">
                    <select id="room" name="room" class="admin-input">
                        @foreach ($rooms as $option)
                            <option value="{{ $option->id }}" @selected($option->is($room))>{{ $option->name }}{{ $option->is_active ? '' : ' (nonaktif)' }}</option>
                        @endforeach
                    </select>
                </x-admin.filter-field>
            @endif
            <x-admin.filter-field label="Bulan" for="month">
                <input id="month" name="month" type="month" value="{{ $monthKey }}" class="admin-input">
            </x-admin.filter-field>
            <button type="submit" class="admin-btn">Tampilkan</button>
        </form>

        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('admin.rates.index', $target + ['month' => $month->subMonth()->format('Y-m')]) }}" class="admin-btn-secondary gap-1.5">
                <span aria-hidden="true">‹</span> {{ $month->subMonth()->translatedFormat('F Y') }}
            </a>
            <h2 class="text-base font-semibold text-slate-900">{{ $extrabeds ? 'Extrabed' : $room->name }}, {{ $month->translatedFormat('F Y') }}</h2>
            <a href="{{ route('admin.rates.index', $target + ['month' => $month->addMonth()->format('Y-m')]) }}" class="admin-btn-secondary gap-1.5">
                {{ $month->addMonth()->translatedFormat('F Y') }} <span aria-hidden="true">›</span>
            </a>
        </div>

        <p class="mt-3 text-sm text-slate-600">
            @if ($extrabeds)
                Jatah adalah jumlah extrabed yang dijual untuk malam itu, untuk semua kamar hotel ini. Terjual dihitung dari booking
                yang menunggu bayar atau lunas dan menginap pada malam itu, dan sisa = jatah − terjual. Extrabed hanya bisa dipesan
                bila setiap malam masa menginap punya harga dan sisanya cukup; harga 0 berarti malam itu tidak dijual.
            @else
                Jatah adalah jumlah kamar yang dijual untuk malam itu. Terjual dihitung dari booking yang menunggu bayar atau lunas, dan
                sisa = jatah − terjual. Harga 0 berarti malam itu tidak dijual.
            @endif
        </p>

        <ol class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-7" aria-label="Kalender {{ $month->translatedFormat('F Y') }}">
            @foreach (RateController::WEEKDAYS as $label)
                <li class="hidden text-center text-xs font-semibold text-slate-500 sm:block" aria-hidden="true">{{ $label }}</li>
            @endforeach
            @for ($i = 0; $i < $offset; $i++)
                <li class="hidden sm:block" aria-hidden="true"></li>
            @endfor
            @foreach ($nights as $night)
                {{-- Blok @php, bukan @php(...) sebaris: Blade memasangkan @php sebaris dengan @endphp berikutnya. --}}
                @php
                    [$stateLabel, $stateClass] = $states[$night->state()->value];
                @endphp
                <li @class([
                    'rounded-md border p-2 text-xs',
                    $stateClass,
                    'opacity-60' => $night->past,
                    'ring-2 ring-slate-900' => $editing?->date->equalTo($night->date),
                ])>
                    <div class="flex items-baseline justify-between gap-1">
                        <span class="font-semibold text-slate-900">
                            {{ $night->date->day }}<span class="sm:hidden"> {{ $night->date->translatedFormat('l') }}</span>
                        </span>
                        <span>{{ $stateLabel }}</span>
                    </div>
                    <div class="mt-1 text-sm font-medium text-slate-900">{{ $night->price === null ? '—' : Money::rupiah($night->price) }}</div>
                    <div>Jatah {{ $night->allotment ?? '—' }}</div>
                    <div>Terjual {{ $night->sold }} · Sisa {{ $night->left() }}</div>
                    @if ($night->oversold())
                        <div class="font-medium text-red-700">Terjual melebihi jatah</div>
                    @endif
                    @unless ($night->past)
                        <a href="{{ route('admin.rates.index', $here + ['date' => $night->date->toDateString()]) }}#ubah" class="admin-link mt-1 inline-block">
                            Ubah<span class="sr-only"> {{ $night->date->translatedFormat('j F Y') }}</span>
                        </a>
                    @endunless
                </li>
            @endforeach
        </ol>

        @if ($editing !== null)
            <x-admin.card :title="'Ubah malam '.$editing->date->translatedFormat('l, j F Y')" id="ubah" class="mt-4 scroll-mt-4">
                <p>
                    Terjual {{ $editing->sold }} {{ $unit }}. Isian yang dikosongkan tidak diubah.
                    @if ($editing->price !== null) Untuk menghapus harga dan jatahnya, pakai <strong>Jadikan belum diatur</strong>. @endif
                </p>
                <form method="POST" action="{{ route('admin.rates.update') }}" class="mt-3 flex flex-wrap items-end gap-3">
                    @csrf
                    <input type="hidden" name="form" value="night">
                    @foreach ($target as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <input type="hidden" name="date" value="{{ $editing->date->toDateString() }}">
                    <x-admin.filter-field label="Harga (Rp)" for="night-price">
                        <input id="night-price" name="price" type="number" min="0" max="{{ NightlyRates::MAX_PRICE }}" step="1"
                               value="{{ $nightOld ? old('price') : $editing->price }}" class="admin-input w-40">
                    </x-admin.filter-field>
                    <x-admin.filter-field :label="'Jatah ('.$unit.')'" for="night-allotment">
                        <input id="night-allotment" name="allotment" type="number" min="0" max="{{ NightlyRates::MAX_ALLOTMENT }}" step="1"
                               value="{{ $nightOld ? old('allotment') : $editing->allotment }}" class="admin-input w-28">
                    </x-admin.filter-field>
                    <button type="submit" class="admin-btn">Simpan</button>
                    <a href="{{ route('admin.rates.index', $here) }}" class="admin-btn-secondary">Batal</a>
                </form>
                @foreach (['date', 'price', 'allotment'] as $field)
                    @error($field)
                        <p class="mt-2 text-sm text-red-700">{{ $message }}</p>
                    @enderror
                @endforeach
                @if ($editing->price !== null)
                    <details class="mt-4">
                        <summary class="cursor-pointer text-sm font-medium text-red-700">Jadikan belum diatur</summary>
                        <form method="POST" action="{{ route('admin.rates.update') }}" class="mt-2">
                            @csrf
                            <input type="hidden" name="form" value="night">
                            @foreach ($target as $name => $value)
                                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                            @endforeach
                            <input type="hidden" name="date" value="{{ $editing->date->toDateString() }}">
                            <input type="hidden" name="clear" value="1">
                            <p class="text-slate-600">Harga dan jatah malam ini dihapus, jadi malam ini tidak bisa dipesan sampai diisi lagi. Booking yang sudah ada tetap berlaku.</p>
                            <button type="submit" class="admin-btn-danger mt-2">Ya, jadikan belum diatur</button>
                        </form>
                    </details>
                @endif
            </x-admin.card>
        @endif

        <x-admin.card title="Ubah banyak malam" id="massal" class="mt-4">
            <form method="POST" action="{{ route('admin.rates.bulk') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="form" value="bulk">
                @foreach ($target as $name => $value)
                    <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                @endforeach
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <x-admin.filter-field label="Dari tanggal" for="bulk-from">
                        <input id="bulk-from" name="from" type="date" min="{{ today()->toDateString() }}" required
                               value="{{ $bulkOld ? old('from') : '' }}" class="admin-input">
                    </x-admin.filter-field>
                    <x-admin.filter-field label="Sampai tanggal" for="bulk-to">
                        <input id="bulk-to" name="to" type="date" min="{{ today()->toDateString() }}" required
                               value="{{ $bulkOld ? old('to') : '' }}" class="admin-input">
                    </x-admin.filter-field>
                    <x-admin.filter-field label="Harga (Rp)" for="bulk-price">
                        <input id="bulk-price" name="price" type="number" min="0" max="{{ NightlyRates::MAX_PRICE }}" step="1"
                               value="{{ $bulkOld ? old('price') : '' }}" class="admin-input">
                    </x-admin.filter-field>
                    <x-admin.filter-field :label="'Jatah ('.$unit.')'" for="bulk-allotment">
                        <input id="bulk-allotment" name="allotment" type="number" min="0" max="{{ NightlyRates::MAX_ALLOTMENT }}" step="1"
                               value="{{ $bulkOld ? old('allotment') : '' }}" class="admin-input">
                    </x-admin.filter-field>
                </div>
                <fieldset>
                    <legend class="text-xs font-medium text-slate-600">Hari</legend>
                    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-2">
                        @foreach (RateController::WEEKDAYS as $value => $label)
                            <label class="flex items-center gap-1.5">
                                <input type="checkbox" name="days[]" value="{{ $value }}"
                                       @checked(in_array($value, array_map('intval', $bulkOld ? (array) old('days', []) : array_keys(RateController::WEEKDAYS)), true))>
                                {{ $label }}
                            </label>
                        @endforeach
                    </div>
                </fieldset>
                <p class="text-xs text-slate-500">
                    Isian harga atau jatah yang dikosongkan tidak diubah. Malam yang belum punya tarif dibuat, dan isiannya yang
                    dikosongkan diisi 0. Untuk menghapus harga dan jatah malam yang dipilih, pakai <strong>Jadikan belum diatur</strong>.
                    Paling panjang {{ NightlyRates::MAX_NIGHTS }} malam sekaligus.
                </p>
                @if ($extrabeds && ($hotel->extrabed_default_price !== null || $hotel->extrabed_default_allotment !== null))
                    <p class="text-xs text-slate-500">
                        Bawaan hotel dari sistem lama: harga {{ $hotel->extrabed_default_price === null ? '—' : Money::rupiah($hotel->extrabed_default_price) }},
                        jatah {{ $hotel->extrabed_default_allotment ?? '—' }}. Bawaan ini tidak dipakai otomatis; setiap malam perlu tarifnya sendiri.
                    </p>
                @endif
                @foreach (['from', 'to', 'days', 'price', 'allotment'] as $field)
                    @if ($bulkErrors->has($field))
                        <p class="text-sm text-red-700">{{ $bulkErrors->first($field) }}</p>
                    @endif
                @endforeach
                <div class="flex flex-wrap items-start gap-x-6 gap-y-3">
                    <button type="submit" class="admin-btn">Terapkan ke malam yang dipilih</button>
                    <details class="pt-2">
                        <summary class="cursor-pointer text-sm font-medium text-red-700">Jadikan belum diatur</summary>
                        <p class="mt-2 max-w-prose text-slate-600">
                            Harga dan jatah malam yang dipilih dihapus, apa pun isian harga dan jatahnya, jadi malam itu tidak bisa
                            dipesan sampai diisi lagi. Booking yang sudah ada tetap berlaku.
                        </p>
                        <button type="submit" name="clear" value="1" class="admin-btn-danger mt-2">Ya, jadikan belum diatur</button>
                    </details>
                </div>
            </form>
        </x-admin.card>

        {{-- Jejak perubahan harga dan jatah (matriks fitur E-26). --}}
        <x-admin.card title="Riwayat perubahan" class="mt-4">
            @if ($history->isEmpty())
                <p>Belum ada perubahan yang dicatat untuk {{ $extrabeds ? 'extrabed hotel ini' : 'kamar ini' }}.</p>
            @else
                <ol class="space-y-3">
                    @foreach ($history as $entry)
                        <li class="border-l-2 border-slate-200 pl-3">
                            <div class="flex flex-wrap gap-x-3 text-xs text-slate-500">
                                <span>{{ $entry->created_at?->translatedFormat('j M Y, H:i') }}</span>
                                <span>{{ ActivityEntry::actor($entry) }}</span>
                            </div>
                            <div class="font-medium text-slate-900">{{ $entry->description }}</div>
                            <x-admin.rate-change-detail :entry="$entry" />
                        </li>
                    @endforeach
                </ol>
            @endif
        </x-admin.card>
    @endif
</x-layouts.admin>
