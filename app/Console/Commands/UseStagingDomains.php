<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Hotel\Hotel;
use App\Domain\Hotel\HotelDomain;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Domain hotel di staging. Impor data lama membawa domain produksi hotel, misalnya cor.dominicgroups.com, sebagai domain
 * utama, sehingga tautan antarhotel dan alamat situs di email staging mengarah ke situs produksi. Perintah ini membuat
 * pasangan setiap domain produksi di bawah induk staging, misalnya cor.dominicgroups.satriatech.com, lalu menjadikan
 * salah satunya domain utama hotel. Domain produksi tetap tersimpan sebagai domain kedua. Situs staging tidak pernah
 * menerimanya, karena web server hanya meneruskan host staging ke situs itu.
 *
 * Domain utama mengikuti domain utama produksi hasil impor. Bila tidak ada domain produksi yang menjadi domain utama,
 * karena perintah ini sudah pernah dijalankan, domain utama staging yang ada dipertahankan, termasuk pilihan staf di
 * panel; tanpa itu, dipakai pasangan domain produksi pertama. Jadi perintah ini aman dijalankan berulang, dan perlu
 * dijalankan lagi setelah setiap legacy:import, yang menjadikan domain produksi domain utama kembali.
 *
 * Di lokal, HotelSeeder melakukan hal yang sama untuk host .localhost. Di produksi perintah ini ditolak.
 */
final class UseStagingDomains extends Command
{
    protected $signature = 'hotels:staging-domains
        {parent : Induk host staging, misalnya dominicgroups.satriatech.com}
        {--from=dominicgroups.com : Induk domain produksi yang dipasangkan}';

    protected $description = 'Menjadikan host di bawah induk staging domain utama setiap hotel, sebagai pasangan domain produksinya.';

    public function handle(): int
    {
        if ($this->getLaravel()->isProduction()) {
            $this->error('Perintah ini hanya untuk staging. Di produksi, domain utama hotel berasal dari impor dan panel admin.');

            return self::FAILURE;
        }

        $parent = $this->host($this->argument('parent'));
        $from = $this->host($this->option('from'));

        if ($parent === null || $from === null) {
            $this->error('Tulis induk host tanpa skema, port, dan garis miring, misalnya dominicgroups.satriatech.com.');

            return self::FAILURE;
        }

        if ($parent === $from) {
            $this->error('Induk staging harus berbeda dari induk domain produksi.');

            return self::FAILURE;
        }

        $plans = [];

        foreach (Hotel::query()->with(['domains' => fn ($query) => $query->orderBy('id')])->orderBy('id')->get() as $hotel) {
            $pairs = $this->pairs($hotel, $from, $parent);

            if ($pairs === []) {
                $this->warn("Dilewati: hotel {$hotel->id} ({$hotel->name}) tidak punya domain di bawah {$from}.");

                continue;
            }

            $plans[] = ['hotel' => $hotel, 'hosts' => array_values($pairs), 'primary' => $this->primaryHost($hotel, $pairs, $parent)];
        }

        if ($plans === []) {
            $this->error("Tidak ada domain hotel di bawah {$from}. Jalankan legacy:import dulu, atau periksa --from.");

            return self::FAILURE;
        }

        if (! $this->canWrite($plans)) {
            $this->error('Tidak ada yang diubah.');

            return self::FAILURE;
        }

        [$created, $changed] = DB::transaction(fn (): array => $this->write($plans));

        $this->table(['ID', 'Hotel', 'Host staging', 'Utama'], $this->rows($plans, $parent));

        if ($created === 0 && $changed === 0) {
            $this->info('Tidak ada yang berubah: setiap hotel sudah memakai host staging sebagai domain utama.');

            return self::SUCCESS;
        }

        $this->info("Host staging dibuat: {$created}. Domain utama diganti: {$changed} hotel.");

        if ($created > 0) {
            $this->line('Host baru juga perlu record DNS dan Sub Domain di CyberPanel (bukan Domain Alias), dengan sertifikat HTTPS sendiri, sebelum bisa dibuka.');
        }

        return self::SUCCESS;
    }

    private function host(mixed $value): ?string
    {
        $host = is_string($value) ? strtolower(trim($value)) : '';

        return preg_match(HotelDomain::HOST_PATTERN, $host) === 1 ? $host : null;
    }

    /**
     * Domain hotel yang satu tingkat di bawah induk produksi, beserta pasangannya di bawah induk staging, dalam urutan id.
     * Misalnya cor.dominicgroups.com => cor.dominicgroups.satriatech.com.
     *
     * @return array<string, string>
     */
    private function pairs(Hotel $hotel, string $from, string $parent): array
    {
        $pairs = [];

        foreach ($hotel->domains as $domain) {
            $label = str_ends_with($domain->host, '.'.$from) ? substr($domain->host, 0, -strlen('.'.$from)) : null;

            if ($label !== null && ! str_contains($label, '.')) {
                $pairs[$domain->host] = $label.'.'.$parent;
            }
        }

        return $pairs;
    }

    /**
     * Pasangan domain utama produksi; bila tidak ada domain produksi yang menjadi domain utama, domain utama yang sudah ada
     * di bawah induk staging; selain itu, pasangan domain produksi pertama.
     *
     * @param  non-empty-array<string, string>  $pairs
     */
    private function primaryHost(Hotel $hotel, array $pairs, string $parent): string
    {
        $production = $hotel->domains->first(fn (HotelDomain $domain): bool => $domain->is_primary && isset($pairs[$domain->host]));

        if ($production !== null) {
            return $pairs[$production->host];
        }

        $staging = $hotel->domains->first(fn (HotelDomain $domain): bool => $domain->is_primary && str_ends_with($domain->host, '.'.$parent));

        return $staging->host ?? reset($pairs);
    }

    /**
     * Semua host staging diperiksa sebelum ada yang ditulis: host yang sudah milik hotel lain, atau yang dipakai situs grup,
     * membatalkan seluruh perintah.
     *
     * @param  list<array{hotel: Hotel, hosts: list<string>, primary: string}>  $plans
     */
    private function canWrite(array $plans): bool
    {
        /** @var list<string> $landingHosts */
        $landingHosts = config('tenancy.landing_hosts');
        $owners = HotelDomain::query()->whereIn('host', array_merge(...array_column($plans, 'hosts')))->pluck('hotel_id', 'host');
        $valid = true;

        foreach ($plans as $plan) {
            foreach ($plan['hosts'] as $host) {
                if (in_array($host, $landingHosts, true)) {
                    $this->error("{$host} dipakai situs grup (LANDING_HOSTS).");
                    $valid = false;
                } elseif ($owners->has($host) && $owners->get($host) !== $plan['hotel']->id) {
                    $this->error("{$host} sudah terdaftar untuk hotel {$owners->get($host)}.");
                    $valid = false;
                }
            }
        }

        return $valid;
    }

    /**
     * @param  list<array{hotel: Hotel, hosts: list<string>, primary: string}>  $plans
     * @return array{int, int} jumlah host yang dibuat dan jumlah hotel yang domain utamanya diganti
     */
    private function write(array $plans): array
    {
        $created = 0;
        $changed = 0;

        foreach ($plans as ['hotel' => $hotel, 'hosts' => $hosts, 'primary' => $primary]) {
            foreach ($hosts as $host) {
                if ($hotel->domains->doesntContain('host', $host)) {
                    $hotel->domains()->create(['host' => $host, 'is_primary' => false]);
                    $created++;
                }
            }

            if ($hotel->domains->where('is_primary', true)->pluck('host')->all() !== [$primary]) {
                $hotel->domains()->where('is_primary', true)->where('host', '!=', $primary)->update(['is_primary' => false]);
                $hotel->domains()->where('host', $primary)->update(['is_primary' => true]);
                $changed++;
            }
        }

        return [$created, $changed];
    }

    /**
     * Host staging setiap hotel setelah perintah berjalan, untuk dicocokkan dengan Sub Domain di CyberPanel.
     *
     * @param  list<array{hotel: Hotel, hosts: list<string>, primary: string}>  $plans
     * @return list<list<string>>
     */
    private function rows(array $plans, string $parent): array
    {
        $rows = [];

        foreach ($plans as ['hotel' => $hotel]) {
            foreach ($hotel->domains()->orderBy('id')->get() as $domain) {
                if (str_ends_with($domain->host, '.'.$parent)) {
                    $rows[] = [(string) $hotel->id, $hotel->name, $domain->host, $domain->is_primary ? 'ya' : ''];
                }
            }
        }

        return $rows;
    }
}
