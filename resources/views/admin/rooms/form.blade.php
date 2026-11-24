@php
    use App\Domain\Inventory\NightlyRates;
    use App\Http\Admin\Controllers\RoomController;

    $editing = $room->exists;
    // Setelah validasi gagal, kotak centang mengikuti isian yang dikirim, termasuk yang tidak dicentang.
    $fromOld = session()->hasOldInput();
    $checked = fn (string $field): bool => $fromOld ? (bool) old($field) : (bool) $room->{$field};
    $describedBy = fn (string $field, bool $hint = false): string => trim(($hint ? $field.'-hint ' : '').($errors->has($field) ? $field.'-error' : ''));
    $options = [
        'includes_breakfast' => ['Sarapan termasuk', null],
        'has_wifi' => ['Wifi', null],
        'is_smoking' => ['Boleh merokok', null],
        'allows_extrabed' => ['Boleh memesan extrabed', 'Harga dan jatah extrabed diatur per malam di kalender extrabed hotel.'],
        'is_active' => ['Aktif', 'Kamar nonaktif tidak tampil di situs dan tidak bisa dipesan; tarif dan booking lamanya tetap tersimpan.'],
    ];
@endphp

{{-- Tambah dan ubah kamar hotel aktif (matriks fitur E-11). --}}
<x-layouts.admin :title="$editing ? 'Ubah kamar' : 'Tambah kamar'">
    <a href="{{ route('admin.rooms.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> Daftar kamar</a>
    <h2 class="mt-3 text-lg font-semibold text-slate-900">{{ $editing ? $room->name : 'Kamar baru' }}</h2>

    <form id="room-form" method="POST" action="{{ $editing ? route('admin.rooms.update', ['room' => $room->id]) : route('admin.rooms.store') }}"
          class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5" novalidate>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="grid gap-5 sm:grid-cols-2">
            <x-admin.form-field label="Nama kamar" for="name">
                <input id="name" name="name" type="text" maxlength="80" required class="admin-input" value="{{ old('name', $room->name) }}"
                       @if ($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif>
            </x-admin.form-field>

            <x-admin.form-field label="Tipe kamar" for="room_type_id">
                <select id="room_type_id" name="room_type_id" required class="admin-input"
                        @if ($errors->has('room_type_id')) aria-invalid="true" aria-describedby="room_type_id-error" @endif>
                    <option value="">Pilih tipe kamar</option>
                    @foreach ($types as $type)
                        <option value="{{ $type->id }}" @selected((int) old('room_type_id', $room->room_type_id) === $type->id)>{{ $type->name }}</option>
                    @endforeach
                </select>
                <a href="{{ route('admin.room-types.index') }}" class="admin-link mt-1 inline-block text-xs">Kelola tipe kamar</a>
            </x-admin.form-field>
        </div>

        <x-admin.form-field label="Deskripsi" for="description" hint="Tampil di halaman kamar situs hotel. Boleh dikosongkan.">
            <textarea id="description" name="description" rows="4" maxlength="2000" class="admin-input"
                      aria-describedby="{{ $describedBy('description', true) }}"
                      @if ($errors->has('description')) aria-invalid="true" @endif>{{ old('description', $room->description) }}</textarea>
        </x-admin.form-field>

        <div class="grid gap-5 sm:grid-cols-3">
            <x-admin.form-field label="Kapasitas (tamu)" for="capacity" hint="Tamu paling banyak per kamar.">
                <input id="capacity" name="capacity" type="number" min="1" max="{{ RoomController::MAX_CAPACITY }}" step="1" required class="admin-input"
                       value="{{ old('capacity', $room->capacity) }}" aria-describedby="{{ $describedBy('capacity', true) }}"
                       @if ($errors->has('capacity')) aria-invalid="true" @endif>
            </x-admin.form-field>

            <fieldset>
                <legend class="block text-sm font-medium text-slate-800">Jenis kasur</legend>
                <div class="mt-2 flex gap-4">
                    @foreach (RoomController::BED_TYPES as $value => $label)
                        <label class="flex items-center gap-1.5 text-sm">
                            <input type="radio" name="bed_type" value="{{ $value }}" @checked(old('bed_type', $room->bed_type?->value) === $value)>
                            {{ $label }}
                        </label>
                    @endforeach
                </div>
                @error('bed_type')
                    <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </fieldset>

            <x-admin.form-field label="Harga normal (Rp)" for="base_price"
                                hint="Dicoret di situs bila harga malam itu lebih murah, dan dipakai bila malam itu belum punya tarif.">
                <input id="base_price" name="base_price" type="text" inputmode="numeric" maxlength="15" required class="admin-input"
                       value="{{ old('base_price', $room->base_price) }}" aria-describedby="{{ $describedBy('base_price', true) }}"
                       @if ($errors->has('base_price')) aria-invalid="true" @endif>
            </x-admin.form-field>
        </div>

        <fieldset>
            <legend class="block text-sm font-medium text-slate-800">Fasilitas dan status</legend>
            <div class="mt-2 grid gap-3 sm:grid-cols-2">
                @foreach ($options as $field => [$label, $hint])
                    <label class="flex items-start gap-2 text-sm">
                        <input type="checkbox" name="{{ $field }}" value="1" class="mt-0.5" @checked($checked($field))>
                        <span>
                            {{ $label }}
                            @if ($hint !== null)
                                <span class="block text-xs text-slate-500">{{ $hint }}</span>
                            @endif
                        </span>
                    </label>
                @endforeach
            </div>
        </fieldset>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">{{ $editing ? 'Simpan kamar' : 'Tambah kamar' }}</button>
            <a href="{{ route('admin.rooms.index') }}" class="admin-btn-secondary">Batal</a>
        </div>
    </form>

    @if ($editing)
        <x-admin.card title="Gambar kamar" id="gambar" class="mt-4 scroll-mt-4">
            <x-admin.image-manager :images="$images" :upload="route('admin.rooms.images.store', ['room' => $room->id])"
                                   move-route="admin.rooms.images.move" delete-route="admin.rooms.images.destroy"
                                   :params="['room' => $room->id]" :label="$room->name" />
        </x-admin.card>

        <x-admin.card title="Harga dan jatah" class="mt-4">
            <p>Harga dan jatah per malam diatur di kalender. Kamar baru belum bisa dipesan sebelum malamnya punya harga dan jatah.</p>
            <a href="{{ route('admin.rates.index', ['room' => $room->id]) }}" class="admin-btn-secondary mt-3">Buka kalender kamar ini</a>
        </x-admin.card>

        <x-admin.card title="Hapus kamar" class="mt-4">
            @if ($room->is_active)
                <p>Nonaktifkan kamar ini dulu supaya tidak bisa dipesan lagi, baru hapus. Kamar nonaktif juga sudah tidak tampil di situs.</p>
            @elseif ($unfinished > 0)
                <p>Kamar ini masih punya {{ $unfinished }} booking yang belum selesai (menunggu bayar atau lunas, belum check-out). Hapus setelah booking itu selesai.</p>
            @else
                <p>Kamar yang dihapus hilang dari panel admin dan situs. Booking lamanya tetap menyimpan nama kamar ini.</p>
                <form id="room-delete" method="POST" action="{{ route('admin.rooms.destroy', ['room' => $room->id]) }}" class="mt-3 space-y-3">
                    @csrf
                    @method('DELETE')
                    <label class="flex items-center gap-2">
                        <input type="checkbox" name="confirm" value="1" required>
                        Ya, hapus kamar {{ $room->name }}
                    </label>
                    @error('confirm')
                        <p class="text-sm text-red-700">{{ $message }}</p>
                    @enderror
                    <button type="submit" class="admin-btn-danger">Hapus kamar</button>
                </form>
            @endif
        </x-admin.card>

        <x-admin.history :entries="$history" class="mt-4" empty="Belum ada perubahan yang tercatat untuk kamar ini." />
    @endif
</x-layouts.admin>
