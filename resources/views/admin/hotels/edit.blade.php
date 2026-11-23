@php
    use App\Domain\Hotel\Hotel;
    use App\Domain\Staff\Staff;
    use App\Http\Admin\Controllers\HotelController;

    // Formulir data hotel dan formulir domain mengirim isian "form", supaya isian sebelumnya hanya dipakai formulirnya sendiri.
    // Tanpa itu, galat di formulir domain membuat kotak centang formulir hotel tampil tidak tercentang.
    $fromOld = old('form') === 'hotel';
    $pickup = $fromOld ? (bool) old('offers_pickup') : $hotel->offers_pickup;
    $active = $fromOld ? (bool) old('is_active') : $hotel->is_active;
    $links = $hotel->socialLinks();
    $domainErrors = $errors->getBag('domain');
    $domains = $hotel->domains->sortBy([['is_primary', 'desc'], ['host', 'asc']]);
    $describedBy = fn (string $field, bool $hint = true): string => trim(($hint ? $field.'-hint ' : '').($errors->has($field) ? $field.'-error' : ''));
    $group = 'space-y-5 border-t border-slate-200 pt-5';
    $groupTitle = 'text-base font-semibold text-slate-900';
@endphp

{{-- Data, gambar, domain, dan status satu hotel, beserta jejak perubahannya (matriks fitur E-22). --}}
<x-layouts.admin :title="$hotel->name">
    <a href="{{ route('admin.hotels.index') }}" class="admin-link text-sm"><span aria-hidden="true">‹</span> Hotel</a>
    <div class="mt-3 flex flex-wrap items-center gap-3">
        <h2 class="text-lg font-semibold text-slate-900">{{ $hotel->name }}</h2>
        <span class="font-mono text-sm text-slate-500">{{ $hotel->code }}</span>
        @if ($hotel->is_active)
            <x-admin.badge tone="green">Aktif</x-admin.badge>
            @if ($hotel->url() !== null)
                <a href="{{ $hotel->url() }}" target="_blank" rel="noopener" class="admin-link text-sm">Buka situs</a>
            @endif
        @else
            <x-admin.badge>Nonaktif</x-admin.badge>
        @endif
    </div>

    <form id="hotel-form" method="POST" action="{{ route('admin.hotels.update', ['hotel' => $hotel->id]) }}" enctype="multipart/form-data" novalidate
          class="mt-4 space-y-5 rounded-lg border border-slate-200 bg-white p-5">
        @csrf
        @method('PUT')
        <input type="hidden" name="form" value="hotel">

        <div class="grid gap-5 sm:grid-cols-2">
            <x-admin.form-field label="Nama hotel" for="name">
                <input id="name" name="name" type="text" maxlength="{{ HotelController::MAX_NAME }}" required autocomplete="off" class="admin-input"
                       value="{{ old('name', $hotel->name) }}" @if ($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif>
            </x-admin.form-field>
            <div>
                <p class="text-sm font-medium text-slate-800">Kode</p>
                <p class="mt-2 font-mono text-sm text-slate-900">{{ $hotel->code }}</p>
                <p class="mt-1 text-xs text-slate-500">Awalan kode booking, jadi tidak bisa diganti.</p>
            </div>
        </div>

        <x-admin.form-field label="Deskripsi" for="description" hint="Teks biasa. Dipakai mesin pencari bila overview di konten beranda kosong.">
            <textarea id="description" name="description" rows="5" maxlength="{{ HotelController::MAX_DESCRIPTION }}" class="admin-input"
                      aria-describedby="{{ $describedBy('description') }}" @if ($errors->has('description')) aria-invalid="true" @endif>{{ old('description', $hotel->description) }}</textarea>
        </x-admin.form-field>

        <div class="{{ $group }}">
            <h3 class="{{ $groupTitle }}">Kontak untuk tamu</h3>
            <x-admin.form-field label="Alamat" for="address" hint="Tampil di kaki situs, kartu hotel di beranda grup, dan invoice.">
                <textarea id="address" name="address" rows="2" maxlength="{{ HotelController::MAX_ADDRESS }}" class="admin-input"
                          aria-describedby="{{ $describedBy('address') }}" @if ($errors->has('address')) aria-invalid="true" @endif>{{ old('address', $hotel->address) }}</textarea>
            </x-admin.form-field>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.form-field label="Email" for="email" hint="Tampil di kaki situs.">
                    <input id="email" name="email" type="email" maxlength="150" autocomplete="off" class="admin-input"
                           value="{{ old('email', $hotel->email) }}" aria-describedby="{{ $describedBy('email') }}" @if ($errors->has('email')) aria-invalid="true" @endif>
                </x-admin.form-field>
                <x-admin.form-field label="Telepon" for="phone" hint="Tampil di kaki situs dan invoice.">
                    <input id="phone" name="phone" type="tel" maxlength="30" autocomplete="off" class="admin-input"
                           value="{{ old('phone', $hotel->phone) }}" aria-describedby="{{ $describedBy('phone') }}" @if ($errors->has('phone')) aria-invalid="true" @endif>
                </x-admin.form-field>
                <x-admin.form-field label="Ponsel dan WhatsApp" for="mobile_phone" hint="Tampil di kaki situs, juga nomor tombol WhatsApp di situs.">
                    <input id="mobile_phone" name="mobile_phone" type="tel" maxlength="30" autocomplete="off" class="admin-input"
                           value="{{ old('mobile_phone', $hotel->mobile_phone) }}" aria-describedby="{{ $describedBy('mobile_phone') }}" @if ($errors->has('mobile_phone')) aria-invalid="true" @endif>
                </x-admin.form-field>
                <x-admin.form-field label="Tautan Google Maps" for="maps_url" hint="Untuk mesin pencari; tidak tampil di situs.">
                    <input id="maps_url" name="maps_url" type="url" maxlength="{{ HotelController::MAX_MAPS_URL }}" autocomplete="off" class="admin-input"
                           value="{{ old('maps_url', $hotel->maps_url) }}" aria-describedby="{{ $describedBy('maps_url') }}" @if ($errors->has('maps_url')) aria-invalid="true" @endif>
                </x-admin.form-field>
            </div>
        </div>

        {{-- Garis pemisah di pembungkus, bukan di fieldset, supaya tidak menembus judulnya. --}}
        <div class="border-t border-slate-200 pt-5">
        <fieldset class="space-y-5" aria-describedby="social-hint">
            <legend class="{{ $groupTitle }}">Media sosial</legend>
            <p id="social-hint" class="text-xs text-slate-500">
                Tampil di kaki situs dengan labelnya, misalnya nama akun. Kosongkan alamatnya untuk menyembunyikan jaringan itu.
            </p>
            @foreach (Hotel::SOCIAL_NETWORKS as $network => $label)
                @php
                    $urlKey = 'social.'.$network.'.url';
                    $labelKey = 'social.'.$network.'.label';
                @endphp
                <div class="grid gap-2 sm:grid-cols-[7rem_1fr_14rem] sm:items-start" id="sosial-{{ $network }}">
                    <span class="text-sm font-medium text-slate-800 sm:pt-2">{{ $label }}</span>
                    <div>
                        <label for="social-{{ $network }}-url" class="sr-only">Alamat {{ $label }}</label>
                        <input id="social-{{ $network }}-url" name="social[{{ $network }}][url]" type="url" maxlength="{{ HotelController::MAX_SOCIAL_URL }}"
                               autocomplete="off" placeholder="https://" class="admin-input" value="{{ old($urlKey, $links[$network]['url'] ?? null) }}"
                               @if ($errors->has($urlKey)) aria-invalid="true" aria-describedby="social-{{ $network }}-url-error" @endif>
                        @if ($errors->has($urlKey))
                            <p id="social-{{ $network }}-url-error" class="mt-1 text-sm text-red-700">{{ $errors->first($urlKey) }}</p>
                        @endif
                    </div>
                    <div>
                        <label for="social-{{ $network }}-label" class="sr-only">Label {{ $label }}</label>
                        <input id="social-{{ $network }}-label" name="social[{{ $network }}][label]" type="text" maxlength="{{ HotelController::MAX_SOCIAL_LABEL }}"
                               autocomplete="off" placeholder="Label" class="admin-input" value="{{ old($labelKey, $links[$network]['label'] ?? null) }}"
                               @if ($errors->has($labelKey)) aria-invalid="true" aria-describedby="social-{{ $network }}-label-error" @endif>
                        @if ($errors->has($labelKey))
                            <p id="social-{{ $network }}-label-error" class="mt-1 text-sm text-red-700">{{ $errors->first($labelKey) }}</p>
                        @endif
                    </div>
                </div>
            @endforeach
        </fieldset>
        </div>

        <div class="{{ $group }}">
            <h3 class="{{ $groupTitle }}">Untuk staf</h3>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.form-field label="Email reservasi" for="reservation_email"
                                    hint="Penerima email booking baru; tidak tampil di situs. Boleh beberapa alamat, dipisah koma. Bila kosong, email booking dikirim ke email hotel.">
                    <input id="reservation_email" name="reservation_email" type="text" maxlength="150" autocomplete="off" class="admin-input"
                           value="{{ old('reservation_email', $hotel->reservation_email) }}" aria-describedby="{{ $describedBy('reservation_email') }}"
                           @if ($errors->has('reservation_email')) aria-invalid="true" @endif>
                </x-admin.form-field>
                <x-admin.form-field label="WhatsApp petugas" for="staff_whatsapp_number" hint="Catatan internal; tidak tampil di situs.">
                    <input id="staff_whatsapp_number" name="staff_whatsapp_number" type="tel" maxlength="30" autocomplete="off" class="admin-input"
                           value="{{ old('staff_whatsapp_number', $hotel->staff_whatsapp_number) }}" aria-describedby="{{ $describedBy('staff_whatsapp_number') }}"
                           @if ($errors->has('staff_whatsapp_number')) aria-invalid="true" @endif>
                </x-admin.form-field>
            </div>
        </div>

        <div class="{{ $group }}">
            <h3 class="{{ $groupTitle }}">Gambar</h3>
            <div class="grid gap-5 sm:grid-cols-2">
                <x-admin.image-field name="logo" label="Logo" :image="$logo" hint="Tampil di kepala dan kaki situs serta kartu hotel di beranda grup." />
                <x-admin.image-field name="photo" label="Foto utama" :image="$photo" hint="Latar beranda hotel bila belum ada slider, juga gambar saat situs dibagikan." />
            </div>
        </div>

        <div class="{{ $group }}">
            <label class="flex items-start gap-2 text-sm">
                <input type="checkbox" name="offers_pickup" value="1" class="mt-0.5" @checked($pickup)>
                <span>
                    Tawarkan penjemputan
                    <span class="block text-xs text-slate-500">Tamu bisa meminta penjemputan di stasiun atau terminal saat checkout.</span>
                </span>
            </label>
            <div>
                <label class="flex items-start gap-2 text-sm">
                    <input type="checkbox" name="is_active" value="1" class="mt-0.5" @checked($active)
                           @if ($errors->has('is_active')) aria-invalid="true" aria-describedby="is_active-error" @endif>
                    <span>
                        Aktif
                        <span class="block text-xs text-slate-500">
                            Hotel nonaktif tidak tampil untuk tamu: situsnya, termasuk halaman booking dan invoice tamu, tidak bisa dibuka, dan
                            kartunya hilang dari beranda grup. Staf hotel ini tidak bisa membukanya di panel; super admin tetap bisa.
                        </span>
                    </span>
                </label>
                @error('is_active')
                    <p id="is_active-error" class="mt-1 text-sm text-red-700">{{ $message }}</p>
                @enderror
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="admin-btn">Simpan hotel</button>
            <a href="{{ route('admin.hotels.index') }}" class="admin-btn-secondary">Batal</a>
        </div>
    </form>

    <x-admin.card title="Domain" id="domain" class="mt-4">
        <p class="text-slate-600">
            Tamu membuka situs hotel lewat domain ini. Domain utama dipakai untuk tautan ke situs hotel, dan domain lain di bawah induk
            yang sama dialihkan ke domain utama. Domain baru juga perlu diarahkan ke server (DNS) dan diberi sertifikat HTTPS di server;
            halaman ini hanya memberi tahu aplikasi.
        </p>

        @if ($domains->isEmpty())
            <p class="mt-3 rounded-md border border-amber-200 bg-amber-50 px-4 py-3 text-amber-900">Hotel ini belum punya domain, jadi belum bisa diaktifkan.</p>
        @else
            <ul class="mt-3 divide-y divide-slate-100 border-y border-slate-100">
                @foreach ($domains as $domain)
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-2 py-2" id="domain-{{ $domain->id }}">
                        <span class="font-mono break-all text-slate-900">{{ $domain->host }}</span>
                        @if ($domain->is_primary)
                            <x-admin.badge tone="green">Utama</x-admin.badge>
                        @endif
                        <div class="flex flex-wrap items-center gap-3 sm:ml-auto">
                            @unless ($domain->is_primary)
                                <form method="POST" action="{{ route('admin.hotels.domains.primary', ['hotel' => $hotel->id, 'domain' => $domain->id]) }}">
                                    @csrf
                                    @method('PUT')
                                    <button type="submit" class="admin-btn-secondary">Jadikan utama</button>
                                </form>
                            @endunless
                            <details>
                                <summary class="cursor-pointer text-sm font-medium text-red-700">Hapus</summary>
                                <form method="POST" action="{{ route('admin.hotels.domains.destroy', ['hotel' => $hotel->id, 'domain' => $domain->id]) }}" class="mt-2">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="admin-btn-danger">Ya, hapus {{ $domain->host }}</button>
                                </form>
                            </details>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif

        <form id="domain-create" method="POST" action="{{ route('admin.hotels.domains.store', ['hotel' => $hotel->id]) }}" novalidate class="mt-4 space-y-3">
            @csrf
            <input type="hidden" name="form" value="domain">
            <div class="sm:max-w-md">
                <label for="host" class="block text-sm font-medium text-slate-800">Tambah domain</label>
                <input id="host" name="host" type="text" maxlength="191" required autocomplete="off" class="admin-input mt-1"
                       value="{{ old('form') === 'domain' ? old('host') : '' }}"
                       aria-describedby="host-hint{{ $domainErrors->has('host') ? ' host-error' : '' }}" @if ($domainErrors->has('host')) aria-invalid="true" @endif>
                <p id="host-hint" class="mt-1 text-xs text-slate-500">Nama domainnya saja, misalnya {{ strtolower($hotel->code) }}.dominicgroups.com.</p>
                @if ($domainErrors->has('host'))
                    <p id="host-error" class="mt-1 text-sm text-red-700">{{ $domainErrors->first('host') }}</p>
                @endif
            </div>
            @if ($domains->isNotEmpty())
                <label class="flex items-center gap-2 text-sm">
                    <input type="checkbox" name="primary" value="1" @checked(old('form') === 'domain' && old('primary'))>
                    Jadikan domain utama
                </label>
            @endif
            <button type="submit" class="admin-btn-secondary">Tambah domain</button>
        </form>
    </x-admin.card>

    <x-admin.card title="Riwayat perubahan" class="mt-4">
        @if ($history->isEmpty())
            <p>Belum ada perubahan yang tercatat untuk hotel ini.</p>
        @else
            <ul class="divide-y divide-slate-100">
                @foreach ($history as $entry)
                    @php($changes = $entry->getProperty('changes'))
                    <li class="py-2 first:pt-0">
                        <div class="text-slate-900">{{ $entry->description }}</div>
                        @if (is_array($changes) && $changes !== [])
                            <ul class="mt-1 list-disc pl-5 text-slate-700">
                                @foreach ($changes as $change)
                                    <li class="break-words">{{ $change }}</li>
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
