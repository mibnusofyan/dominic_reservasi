<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelEvent;
use App\Domain\Hotel\HotelHistory;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use App\Support\Gallery;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Data hotel (matriks fitur E-22): nama, kontak untuk tamu, data internal, gambar, penjemputan, dan status aktif. Domain
 * diatur di HotelDomainController. Khusus super admin (gate hotel-settings.manage), seperti di sistem lama. Hotel tidak
 * dihapus, hanya dinonaktifkan, karena booking, member, dan kontennya tetap merujuk hotel itu.
 */
final class HotelController extends Controller
{
    public const int MAX_NAME = 150;

    public const int MAX_DESCRIPTION = 2000;

    public const int MAX_ADDRESS = 500;

    public const int MAX_MAPS_URL = 2000;

    public const int MAX_SOCIAL_URL = 255;

    public const int MAX_SOCIAL_LABEL = 50;

    /** 8 sampai 15 angka, boleh dengan spasi, tanda hubung, titik, kurung, atau awalan +. */
    private const string PHONE_PATTERN = '/^\+?(?:[ ().-]*\d){8,15}[ ().-]*$/';

    public function __construct(private readonly HotelHistory $history) {}

    public function index(): View
    {
        return view('admin.hotels.index', [
            'hotels' => Hotel::query()->with('domains')->withCount('rooms')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.hotels.create');
    }

    /**
     * Hotel baru dibuat nonaktif: situsnya belum bisa dibuka tamu sampai super admin menambahkan domain, menyiapkan kamar
     * dan harganya, lalu mengaktifkannya.
     */
    public function store(Request $request): RedirectResponse
    {
        $code = $request->input('code');
        if (is_string($code)) {
            $request->merge(['code' => strtoupper($code)]);
        }

        /** @var array{code: string, name: string} $data */
        $data = $request->validate([
            'code' => ['required', 'string', 'regex:'.Hotel::CODE_PATTERN, Rule::unique('hotels', 'code')],
            'name' => ['required', 'string', 'max:'.self::MAX_NAME],
        ], [
            'code.regex' => 'Kode terdiri dari 2 sampai 10 huruf atau angka, diawali huruf.',
            'code.unique' => 'Kode ini sudah dipakai hotel lain.',
        ], ['code' => 'kode', 'name' => 'nama hotel']);

        $hotel = Hotel::query()->create([...$data, 'offers_pickup' => false, 'is_active' => false]);
        $this->history->record($hotel, HotelEvent::Created, $this->actor($request));

        return redirect()->route('admin.hotels.edit', ['hotel' => $hotel->id])
            ->with('status', $hotel->name.' ditambahkan dalam keadaan nonaktif. Lengkapi datanya dan tambahkan domainnya, lalu aktifkan setelah kamar dan harganya siap.');
    }

    public function edit(int $hotel): View
    {
        $model = Hotel::query()->with('domains')->findOrFail($hotel);

        return view('admin.hotels.edit', [
            'hotel' => $model,
            'logo' => Gallery::images($model, Hotel::LOGO)->first(),
            'photo' => Gallery::images($model, Hotel::PHOTO)->first(),
            'history' => $this->history->of($model),
        ]);
    }

    /**
     * Menyimpan data hotel serta mengganti atau menghapus gambarnya, lalu mencatat perubahannya.
     */
    public function update(Request $request, int $hotel): RedirectResponse
    {
        $model = Hotel::query()->with('domains')->findOrFail($hotel);
        $data = $this->validated($request);

        // Hotel aktif dibuka tamu lewat domainnya, jadi tidak bisa diaktifkan tanpa domain.
        if ($data['is_active'] && $model->domains->isEmpty()) {
            throw ValidationException::withMessages(['is_active' => 'Tambahkan domain dulu sebelum mengaktifkan hotel.']);
        }

        $before = HotelHistory::snapshot($model);
        $model->update($data);
        $this->saveImage($request, $model, 'logo', Hotel::LOGO);
        $this->saveImage($request, $model, 'photo', Hotel::PHOTO);

        $changes = HotelHistory::changes($before, HotelHistory::snapshot($model));
        if ($changes !== []) {
            $this->history->record($model, HotelEvent::Updated, $this->actor($request), $changes);
        }

        return redirect()->route('admin.hotels.edit', ['hotel' => $model->id])->with('status', 'Data hotel disimpan.');
    }

    /**
     * @return array{name: string, description: string|null, address: string|null, email: string|null, reservation_email: string|null,
     *     phone: string|null, mobile_phone: string|null, staff_whatsapp_number: string|null, maps_url: string|null,
     *     social_links: array<string, array{url: string, label: string|null}>|null, offers_pickup: bool, is_active: bool}
     */
    private function validated(Request $request): array
    {
        $phone = ['bail', 'nullable', 'string', 'max:30', 'regex:'.self::PHONE_PATTERN];
        $phoneMessage = ':Attribute tidak sah. Tulis 8 sampai 15 angka, boleh dengan spasi, tanda hubung, titik, kurung, atau awalan +.';
        $networks = array_keys(Hotel::SOCIAL_NETWORKS);
        $socialAttributes = [];
        foreach (Hotel::SOCIAL_NETWORKS as $network => $label) {
            $socialAttributes['social.'.$network.'.url'] = 'alamat '.$label;
            $socialAttributes['social.'.$network.'.label'] = 'label '.$label;
        }

        /** @var array{name: string, description?: string|null, address?: string|null, email?: string|null, reservation_email?: string|null,
         *     phone?: string|null, mobile_phone?: string|null, staff_whatsapp_number?: string|null, maps_url?: string|null,
         *     social?: array<string, array{url?: string|null, label?: string|null}>|null} $data */
        $data = $request->validate([
            'name' => ['required', 'string', 'max:'.self::MAX_NAME],
            'description' => ['nullable', 'string', 'max:'.self::MAX_DESCRIPTION],
            'address' => ['nullable', 'string', 'max:'.self::MAX_ADDRESS],
            'email' => ['nullable', 'string', 'email', 'max:150'],
            'reservation_email' => ['nullable', 'string', 'max:150', self::addressList(...)],
            'phone' => $phone,
            'mobile_phone' => $phone,
            'staff_whatsapp_number' => $phone,
            'maps_url' => ['nullable', 'string', 'max:'.self::MAX_MAPS_URL, 'url:http,https'],
            'social' => ['nullable', 'array:'.implode(',', $networks)],
            'social.*' => ['array'],
            'social.*.url' => ['nullable', 'required_with:social.*.label', 'string', 'max:'.self::MAX_SOCIAL_URL, 'url:http,https'],
            'social.*.label' => ['nullable', 'string', 'max:'.self::MAX_SOCIAL_LABEL],
            'logo' => ['nullable', ...Gallery::fileRules()],
            'photo' => ['nullable', ...Gallery::fileRules()],
        ], [
            'phone.regex' => $phoneMessage,
            'mobile_phone.regex' => $phoneMessage,
            'staff_whatsapp_number.regex' => $phoneMessage,
            'maps_url.url' => 'Tautan Google Maps harus berupa alamat web yang diawali https://.',
            'social.*.url.url' => ':Attribute harus berupa alamat web yang diawali https://.',
            'social.*.url.required_with' => 'Isi :attribute bila labelnya diisi.',
            ...Gallery::fileMessages('logo'),
            ...Gallery::fileMessages('photo'),
        ], [
            'name' => 'nama hotel', 'description' => 'deskripsi', 'address' => 'alamat', 'email' => 'email',
            'reservation_email' => 'email reservasi', 'phone' => 'telepon', 'mobile_phone' => 'ponsel',
            'staff_whatsapp_number' => 'WhatsApp petugas', 'maps_url' => 'tautan Google Maps', 'social' => 'media sosial', 'social.*' => 'media sosial',
            'logo' => 'logo', 'photo' => 'foto utama', ...$socialAttributes,
        ]);

        $social = [];
        foreach ($networks as $network) {
            $url = $data['social'][$network]['url'] ?? null;
            if ($url !== null) {
                $social[$network] = ['url' => $url, 'label' => $data['social'][$network]['label'] ?? null];
            }
        }

        return [
            'name' => $data['name'],
            'description' => self::lines($data['description'] ?? null),
            'address' => self::lines($data['address'] ?? null),
            'email' => $data['email'] ?? null,
            'reservation_email' => $data['reservation_email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'mobile_phone' => $data['mobile_phone'] ?? null,
            'staff_whatsapp_number' => $data['staff_whatsapp_number'] ?? null,
            'maps_url' => $data['maps_url'] ?? null,
            'social_links' => $social === [] ? null : $social,
            'offers_pickup' => $request->boolean('offers_pickup'),
            'is_active' => $request->boolean('is_active'),
        ];
    }

    /**
     * Email reservasi boleh berisi beberapa alamat, dipisah koma, titik koma, atau spasi (Hotel::reservationRecipients()).
     */
    private static function addressList(string $attribute, mixed $value, Closure $fail): void
    {
        foreach (preg_split('/[\s,;]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $address) {
            if (filter_var($address, FILTER_VALIDATE_EMAIL) === false) {
                $fail('Email reservasi berisi alamat yang tidak sah: '.$address.'. Pisahkan beberapa alamat dengan koma.');

                return;
            }
        }
    }

    /**
     * Browser mengirim baris baru isian teks panjang sebagai CRLF; disimpan sebagai LF seperti data hasil impor, supaya
     * menyimpan tanpa mengubah apa pun tidak tercatat sebagai perubahan.
     */
    private static function lines(?string $text): ?string
    {
        return $text === null ? null : str_replace("\r\n", "\n", $text);
    }

    private function saveImage(Request $request, Hotel $hotel, string $field, string $collection): void
    {
        $file = $request->file($field);

        if ($file instanceof UploadedFile) {
            Gallery::replace($hotel, $collection, $file);
        } elseif ($request->boolean('remove_'.$field)) {
            Gallery::clear($hotel, $collection);
        }
    }

    private function actor(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }
}
