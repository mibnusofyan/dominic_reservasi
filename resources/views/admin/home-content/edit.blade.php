@php
    use App\Http\Admin\Controllers\HomeContentController;
    use App\Http\Admin\Controllers\SliderController;

    $value = fn (string $field, string $locale) => old($field.'.'.$locale, $content->{$field}[$locale] ?? '');
@endphp

{{-- Konten beranda situs hotel aktif (matriks fitur E-15): slider, overview, gambar overview, dan judul bagian. --}}
<x-layouts.admin title="Konten beranda">
    <p class="text-sm text-slate-600">
        Isi bahasa Inggris boleh dikosongkan: situs lalu memakai teks bahasa Indonesia, atau judul bawaan untuk judul bagian.
    </p>

    <x-admin.card title="Slider" id="slider" class="mt-4 scroll-mt-4">
        @if ($sliders->isEmpty())
            <p>Belum ada slider. Beranda menampilkan nama hotel di atas foto hotel.</p>
        @else
            <p>Slider tampil bergantian di bagian atas beranda, menurut urutan ini.</p>
            <ol class="mt-3 divide-y divide-slate-100">
                @foreach ($sliders as $slider)
                    @php
                        $image = $slider->getFirstMedia(SliderController::COLLECTION);
                        $label = $slider->title['id'] ?? $slider->title['en'] ?? 'slider '.$loop->iteration;
                    @endphp
                    <li class="flex flex-wrap items-center gap-3 py-3">
                        <x-admin.move-buttons :action="route('admin.sliders.move', ['slider' => $slider->id])" :label="$label"
                                              :first="$loop->first" :last="$loop->last" />
                        @if ($image !== null)
                            <img src="{{ $image->hasGeneratedConversion('thumb') ? $image->getUrl('thumb') : $image->getUrl() }}" alt=""
                                 class="h-14 w-24 rounded object-cover">
                        @else
                            <span class="flex h-14 w-24 items-center justify-center rounded bg-slate-100 px-1 text-center text-xs text-slate-500">Foto hotel</span>
                        @endif
                        <div class="min-w-48 flex-1">
                            <a href="{{ route('admin.sliders.edit', ['slider' => $slider->id]) }}" class="admin-link">{{ $label }}</a>
                            @if (isset($slider->description['id']))
                                <div class="text-xs text-slate-500">{{ $slider->description['id'] }}</div>
                            @endif
                            @if (! isset($slider->title['en']) && isset($slider->title['id']))
                                <div class="text-xs font-medium text-warning">Judul bahasa Inggris belum diisi.</div>
                            @endif
                        </div>
                    </li>
                @endforeach
            </ol>
        @endif
        @if ($sliders->count() < SliderController::MAX_SLIDERS)
            <a href="{{ route('admin.sliders.create') }}" class="admin-btn mt-3">Tambah slider</a>
        @else
            <p class="mt-3 text-sm text-slate-600">Sudah ada {{ SliderController::MAX_SLIDERS }} slider, batas paling banyak.</p>
        @endif
    </x-admin.card>

    <form id="home-content-form" method="POST" action="{{ route('admin.home-content.update') }}" class="mt-4 space-y-4">
        @csrf
        @method('PUT')

        <x-admin.card title="Overview">
            <div class="grid gap-5 lg:grid-cols-2">
                @foreach (HomeContentController::LOCALES as $locale => $language)
                    <div class="space-y-4">
                        <x-admin.form-field :label="'Judul ('.$language.')'" :for="'overview_title_'.$locale" :error="'overview_title.'.$locale">
                            <input id="overview_title_{{ $locale }}" name="overview_title[{{ $locale }}]" type="text"
                                   maxlength="{{ HomeContentController::MAX_TITLE }}" class="admin-input" value="{{ $value('overview_title', $locale) }}">
                        </x-admin.form-field>
                        <x-admin.form-field :label="'Deskripsi ('.$language.')'" :for="'overview_description_'.$locale" :error="'overview_description.'.$locale">
                            <textarea id="overview_description_{{ $locale }}" name="overview_description[{{ $locale }}]" rows="8"
                                      maxlength="{{ HomeContentController::MAX_DESCRIPTION }}" class="admin-input">{{ $value('overview_description', $locale) }}</textarea>
                        </x-admin.form-field>
                    </div>
                @endforeach
            </div>
            <p class="mt-2 text-xs text-slate-500">Teks biasa; baris baru tetap tampil sebagai baris baru di situs.</p>
        </x-admin.card>

        <x-admin.card title="Judul bagian beranda">
            <p>Kosongkan untuk memakai judul bawaan, yang tampil samar di dalam isian.</p>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead class="text-left text-xs font-semibold text-slate-600 uppercase">
                        <tr>
                            <th scope="col" class="py-2 pr-3">Bagian</th>
                            @foreach (HomeContentController::LOCALES as $language)
                                <th scope="col" class="px-3 py-2">{{ $language }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach (HomeContentController::SECTIONS as $section)
                            <tr>
                                <th scope="row" class="py-2 pr-3 text-left font-medium whitespace-nowrap text-slate-700">{{ trans('site.home.sections.'.$section, [], 'id') }}</th>
                                @foreach (HomeContentController::LOCALES as $locale => $language)
                                    @php
                                        $field = 'section_titles.'.$section.'.'.$locale;
                                    @endphp
                                    <td class="min-w-56 px-3 py-2">
                                        <label for="section-{{ $section }}-{{ $locale }}" class="sr-only">Judul {{ trans('site.home.sections.'.$section, [], 'id') }} ({{ $language }})</label>
                                        <input id="section-{{ $section }}-{{ $locale }}" name="section_titles[{{ $section }}][{{ $locale }}]" type="text"
                                               maxlength="{{ HomeContentController::MAX_SECTION_TITLE }}" class="admin-input"
                                               placeholder="{{ trans('site.home.sections.'.$section, [], $locale) }}"
                                               value="{{ old($field, $content->section_titles[$section][$locale] ?? '') }}">
                                        @error($field)
                                            <p class="mt-1 text-sm text-red-700">{{ $message }}</p>
                                        @enderror
                                    </td>
                                @endforeach
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-admin.card>

        <button type="submit" class="admin-btn">Simpan teks beranda</button>
    </form>

    <x-admin.card title="Gambar overview" id="gambar-overview" class="mt-4 scroll-mt-4">
        <x-admin.image-manager :images="$images" :upload="route('admin.home-content.images.store')"
                               move-route="admin.home-content.images.move" delete-route="admin.home-content.images.destroy"
                               :params="[]" label="overview" :max="HomeContentController::OVERVIEW_IMAGES" :cover="false"
                               note="Beranda menampilkan gambar ini di samping overview, bila overview punya judul atau deskripsi." />
    </x-admin.card>
</x-layouts.admin>
