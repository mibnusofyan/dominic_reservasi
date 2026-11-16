<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use App\Domain\Payment\GatewayCode;
use App\Domain\Payment\PaymentAccount;
use App\Domain\Staff\Staff;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Hotel dan domainnya, negara, akun pembayaran, lalu staf beserta role, permission, dan hotelnya.
 */
final class ImportHotelsAndStaff extends Importer
{
    /** Domain kedua hotel 5 di sistem lama; hanya tertulis di kode lama, tidak di tabel. */
    private const array EXTRA_HOSTS = [5 => ['fina.dominicgroups.com']];

    /** Hotel yang menawarkan penjemputan (jawaban hotel, pertanyaan 8). */
    private const array PICKUP_HOTELS = [1, 2];

    /** Jejaring media sosial di tabel hotel lama, beserta alamat profilnya untuk isian yang hanya berupa nama akun. */
    private const array SOCIAL_PROFILES = [
        'facebook' => 'https://www.facebook.com/%s',
        'twitter' => 'https://x.com/%s',
        'instagram' => 'https://www.instagram.com/%s/',
        'youtube' => 'https://www.youtube.com/@%s',
    ];

    /** Kolom hak akses lama → permission baru. */
    private const array PERMISSIONS = [
        'akses_event' => 'events.manage',
        'akses_booking' => 'bookings.manage',
        'akses_staff' => 'staff.manage',
        'akses_gallery' => 'gallery.manage',
        'akses_facilities' => 'facilities.manage',
        'akses_packages' => 'packages.manage',
        'akses_promo' => 'promos.manage',
        'akses_member' => 'members.manage',
        'akses_room' => 'rooms.manage',
        'akses_hotel' => 'hotels.manage',
    ];

    public function run(ImportContext $context): void
    {
        $hotelIds = $this->hotels($context);
        $this->countries($context);
        $this->paymentAccounts($context);
        $this->staff($context, $hotelIds);
    }

    /**
     * @return list<int>
     */
    private function hotels(ImportContext $context): array
    {
        $now = now();
        $extrabed = $context->legacy->table('extrabed')->get()->keyBy('hotel_id');
        $hotels = [];
        $domains = [];

        foreach ($context->legacy->table('hotel')->orderBy('id')->get() as $row) {
            $context->report->read('hotels', 1);

            // Entri semu "All Hotel" bukan hotel; pencarian semua hotel adalah fitur situs grup.
            if (Str::lower((string) $row->hotel_alias) === 'all') {
                $context->report->skip('hotels', 'entri semu "All Hotel"');

                continue;
            }

            $id = (int) $row->id;
            $social = [];

            foreach (self::SOCIAL_PROFILES as $network => $profile) {
                $value = $this->text($row->{'link_'.$network});

                if ($value === null) {
                    continue;
                }

                $url = $this->socialUrl($value, $profile);

                if ($url === null) {
                    $context->report->skip('hotels', 'tautan media sosial tanpa halaman profil dibuang');

                    continue;
                }

                if ($url !== $value) {
                    $context->report->skip('hotels', 'tautan media sosial berupa nama akun diubah menjadi alamat profil');
                }

                $social[$network] = ['url' => $url, 'label' => $this->text($row->{$network})];
            }

            $defaults = $extrabed->get($id);

            $hotels[] = [
                'id' => $id,
                'code' => Str::upper((string) $this->fit($context, 'hotels', 'code', $row->hotel_alias, 10)),
                'name' => (string) $this->fit($context, 'hotels', 'name', $row->hotel_name, 150),
                'description' => $this->text($row->deskripsi),
                'address' => $this->text($row->address),
                'email' => $this->fit($context, 'hotels', 'email', $row->email_hotel, 150),
                'reservation_email' => $this->fit($context, 'hotels', 'reservation_email', $row->email_reservasi, 150),
                'phone' => $this->fit($context, 'hotels', 'phone', $row->telepon_hotel, 30),
                'mobile_phone' => $this->fit($context, 'hotels', 'mobile_phone', $row->handphone_hotel, 30),
                // Nomor WhatsApp petugas; internal, tidak ditampilkan di situs.
                'staff_whatsapp_number' => $this->fit($context, 'hotels', 'staff_whatsapp_number', $row->wa_pentugas, 30),
                'maps_url' => $this->text($row->link_maps),
                'social_links' => $social === [] ? null : json_encode($social),
                'extrabed_default_price' => $defaults === null ? null : $this->int($defaults->price),
                'extrabed_default_allotment' => $defaults === null ? null : $this->int($defaults->qty),
                'offers_pickup' => in_array($id, self::PICKUP_HOTELS, true),
                'is_active' => true,
                'created_at' => $this->timestamp($row->created_at) ?? $now,
                'updated_at' => $this->timestamp($row->updated_at) ?? $now,
            ];

            $hosts = array_merge(
                array_filter([parse_url((string) $row->link_url, PHP_URL_HOST)]),
                self::EXTRA_HOSTS[$id] ?? [],
            );

            foreach ($hosts as $index => $host) {
                $domains[] = [
                    'hotel_id' => $id,
                    'host' => Str::lower((string) $host),
                    'is_primary' => $index === 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        $this->upsert($context, 'hotels', $hotels);
        $this->upsert($context, 'hotel_domains', $domains, ['host']);

        return array_column($hotels, 'id');
    }

    /**
     * Tautan media sosial yang bisa dipakai situs: alamat http(s) yang menunjuk halaman tertentu.
     *
     * Situs lama memasang isian apa adanya sebagai tautan. Isian yang hanya berupa nama akun, misalnya
     * "@CorHotel", menjadi tautan rusak; isian itu diubah menjadi alamat profilnya. Alamat yang hanya menunjuk
     * beranda jejaring, misalnya "https://www.facebook.com/", dan isian lain dibuang.
     */
    private function socialUrl(string $value, string $profile): ?string
    {
        if (preg_match('~^https?://~i', $value) === 1) {
            $parts = parse_url($value);

            if ($parts === false || ($parts['host'] ?? '') === '') {
                return null;
            }

            return trim($parts['path'] ?? '', '/') === '' && ($parts['query'] ?? '') === '' ? null : $value;
        }

        $handle = ltrim($value, '@');

        return preg_match('/^[A-Za-z0-9._-]+$/', $handle) === 1 ? sprintf($profile, $handle) : null;
    }

    private function countries(ImportContext $context): void
    {
        $now = now();
        $rows = [];

        foreach ($context->legacy->table('country')->orderBy('id')->get() as $row) {
            $rows[] = [
                'id' => (int) $row->id,
                'iso2' => Str::upper((string) $row->iso),
                'iso3' => $this->text($row->iso3),
                'name' => (string) $row->nicename,
                'phone_code' => (string) $row->phonecode,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $context->report->read('countries', count($rows));
        $this->upsert($context, 'countries', $rows);
    }

    /**
     * Kredensial Doku. Ditulis lewat model supaya terenkripsi; nilainya tidak pernah dicatat.
     */
    private function paymentAccounts(ImportContext $context): void
    {
        foreach ($context->legacy->table('doku_account')->orderBy('id')->get() as $row) {
            $context->report->read('payment_accounts', 1);

            if ($this->text($row->clinet_id) === null || $this->text($row->secret_key) === null) {
                $context->report->skip('payment_accounts', 'client ID atau secret key kosong');

                continue;
            }

            $account = PaymentAccount::query()->find((int) $row->id) ?? new PaymentAccount;
            $account->forceFill([
                'id' => (int) $row->id,
                'gateway' => GatewayCode::Doku,
                'hotel_id' => null,
                'client_id' => (string) $row->clinet_id,
                'secret_key' => (string) $row->secret_key,
                'fee' => $this->int($row->fee),
                'due_minutes' => max(1, $this->int($row->expayed)),
                'is_active' => true,
            ])->save();

            $context->report->wrote('payment_accounts', 1);
        }
    }

    /**
     * @param  list<int>  $hotelIds
     */
    private function staff(ImportContext $context, array $hotelIds): void
    {
        $now = now();
        $roles = $this->roles($context);
        $rows = [];
        $roleOf = [];

        foreach ($context->legacy->table('petugas')->orderBy('id')->get() as $row) {
            $context->report->read('staff', 1);

            $rows[] = [
                'id' => (int) $row->id,
                'first_name' => (string) $this->fit($context, 'staff', 'first_name', $row->first_name, 50),
                'last_name' => $this->fit($context, 'staff', 'last_name', $row->last_name, 50),
                'email' => Str::lower(trim((string) $row->email)),
                'gender' => match (Str::upper(trim((string) $row->gender))) {
                    'L' => 'male',
                    'P' => 'female',
                    default => null,
                },
                'birth_date' => $this->date($row->birth_date),
                'address' => $this->text($row->address),
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];

            $roleOf[(int) $row->id] = $roles[(int) $row->id_position] ?? null;
        }

        // Password lama tidak dibawa. Kolom password tidak ikut di-upsert, sehingga password
        // yang sudah diatur staf lewat email tidak terhapus bila impor dijalankan lagi.
        $this->upsert($context, 'staff', $rows);

        foreach ($roleOf as $staffId => $role) {
            if ($role === null) {
                $context->report->skip('staff', 'posisi tidak dikenal; staf diimpor tanpa role');

                continue;
            }

            Staff::query()->findOrFail($staffId)->syncRoles([$role]);
        }

        $staffIds = array_column($rows, 'id');
        $pivot = [];

        foreach ($context->legacy->table('staf_hotel')->orderBy('id')->get() as $row) {
            $context->report->read('hotel_staff', 1);
            $key = $row->staf_id.'|'.$row->hotel_id;

            if (! in_array((int) $row->staf_id, $staffIds, true) || ! in_array((int) $row->hotel_id, $hotelIds, true)) {
                $context->report->skip('hotel_staff', 'staf atau hotel tidak ada (termasuk entri "All Hotel")');
            } elseif (isset($pivot[$key])) {
                $context->report->skip('hotel_staff', 'penugasan ganda');
            } else {
                $pivot[$key] = [
                    'hotel_id' => (int) $row->hotel_id,
                    'staff_id' => (int) $row->staf_id,
                    'created_at' => $this->timestamp($row->created_at) ?? $now,
                    'updated_at' => $this->timestamp($row->updated_at) ?? $now,
                ];
            }
        }

        $this->upsert($context, 'hotel_staff', array_values($pivot), ['hotel_id', 'staff_id']);
    }

    /**
     * Posisi lama menjadi role. Posisi dengan "super_admin" menjadi role super admin;
     * posisi lain menjadi role tersendiri dengan permission sesuai kolom "akses_*" yang menyala.
     *
     * @return array<int, string> ID posisi lama → nama role
     */
    private function roles(ImportContext $context): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERMISSIONS as $permission) {
            Permission::findOrCreate($permission, 'staff');
        }

        Role::findOrCreate(Staff::SUPER_ADMIN, 'staff');

        $access = $context->legacy->table('hak_akses')->get()->keyBy('id_position');
        $roles = [];

        foreach ($context->legacy->table('posisi')->orderBy('id_position')->get() as $position) {
            $context->report->read('roles', 1);
            $rights = $access->get($position->id_position);

            if ($rights !== null && $rights->super_admin === 'on') {
                $roles[(int) $position->id_position] = Staff::SUPER_ADMIN;

                continue;
            }

            $name = Str::slug((string) $position->name_position);
            $name = $name === '' ? 'posisi-'.$position->id_position : $name;

            $granted = [];

            foreach (self::PERMISSIONS as $column => $permission) {
                if ($rights !== null && $rights->{$column} === 'on') {
                    $granted[] = $permission;
                }
            }

            Role::findOrCreate($name, 'staff')->syncPermissions($granted);
            $roles[(int) $position->id_position] = $name;
        }

        $context->report->wrote('roles', count(array_unique($roles)));

        return $roles;
    }
}
