<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelDomain;
use App\Domain\Hotel\HotelEvent;
use App\Domain\Hotel\HotelHistory;
use App\Domain\Staff\Staff;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Domain situs hotel (matriks fitur E-22), yang di sistem lama ditulis di kode. ResolveHotel mencari hotel menurut host ini;
 * domain utama dipakai untuk tautan ke situs hotel, dan domain kedua di bawah induk yang sama dialihkan ke domain utama.
 * Hotel aktif selalu punya domain utama. Domain baru tetap perlu DNS dan sertifikat HTTPS di server.
 */
final class HotelDomainController extends Controller
{
    public function __construct(private readonly HotelHistory $history) {}

    /**
     * Domain pertama hotel otomatis menjadi domain utama.
     */
    public function store(Request $request, int $hotel): RedirectResponse
    {
        $model = Hotel::query()->with('domains')->findOrFail($hotel);
        $host = $request->input('host');
        if (is_string($host)) {
            // Alamat yang ditempel dari browser diterima: skema dan garis miring di akhir dibuang.
            $request->merge(['host' => rtrim((string) preg_replace('#^https?://#i', '', strtolower(trim($host))), '/')]);
        }

        /** @var list<string> $landingHosts */
        $landingHosts = config('tenancy.landing_hosts');

        /** @var array{host: string} $data */
        $data = $request->validateWithBag('domain', [
            'host' => ['required', 'string', 'max:191', 'regex:'.HotelDomain::HOST_PATTERN,
                Rule::notIn($landingHosts), Rule::unique('hotel_domains', 'host')],
        ], [
            'host.regex' => 'Tulis nama domainnya saja, misalnya dominic.dominicgroups.com, tanpa garis miring dan port.',
            'host.not_in' => 'Domain ini dipakai situs grup dan panel admin.',
            'host.unique' => 'Domain ini sudah terdaftar.',
        ], ['host' => 'domain']);

        $primary = $model->domains->isEmpty() || $request->boolean('primary');
        DB::transaction(function () use ($model, $data, $primary): void {
            if ($primary) {
                $model->domains()->update(['is_primary' => false]);
            }
            $model->domains()->create(['host' => $data['host'], 'is_primary' => $primary]);
        });

        $changes = ['Domain ditambahkan: '.$data['host'].($primary ? ' (utama)' : '')];
        $this->history->record($model, HotelEvent::Updated, $this->actor($request), $changes);

        return $this->back($model)->with('status', 'Domain '.$data['host'].' ditambahkan.');
    }

    public function makePrimary(Request $request, int $hotel, int $domain): RedirectResponse
    {
        $model = Hotel::query()->findOrFail($hotel);
        $target = $model->domains()->findOrFail($domain);

        if ($target->is_primary) {
            return $this->back($model)->with('status', 'Domain '.$target->host.' sudah menjadi domain utama.');
        }

        DB::transaction(function () use ($model, $target): void {
            $model->domains()->update(['is_primary' => false]);
            $target->update(['is_primary' => true]);
        });
        $this->history->record($model, HotelEvent::Updated, $this->actor($request), ['Domain utama: '.$target->host]);

        return $this->back($model)->with('status', 'Domain '.$target->host.' kini menjadi domain utama.');
    }

    /**
     * Domain utama tidak bisa dihapus selama masih ada domain lain, supaya hotel selalu punya domain utama; domain terakhir
     * hotel aktif juga tidak, supaya situsnya tetap bisa dibuka.
     */
    public function destroy(Request $request, int $hotel, int $domain): RedirectResponse
    {
        $model = Hotel::query()->with('domains')->findOrFail($hotel);
        $target = $model->domains->firstWhere('id', $domain) ?? abort(404);

        if ($model->domains->count() === 1 && $model->is_active) {
            return $this->back($model)->with('error', 'Hotel aktif harus punya domain. Tambahkan domain lain dulu, atau nonaktifkan hotelnya.');
        }
        if ($target->is_primary && $model->domains->count() > 1) {
            return $this->back($model)->with('error', 'Jadikan domain lain domain utama dulu, baru hapus domain ini.');
        }

        $target->delete();
        $this->history->record($model, HotelEvent::Updated, $this->actor($request), ['Domain dihapus: '.$target->host]);

        return $this->back($model)->with('status', 'Domain '.$target->host.' dihapus.');
    }

    private function back(Hotel $hotel): RedirectResponse
    {
        return redirect()->route('admin.hotels.edit', ['hotel' => $hotel->id])->withFragment('domain');
    }

    private function actor(Request $request): Staff
    {
        /** @var Staff $staff */
        $staff = $request->user('staff');

        return $staff;
    }
}
