<?php

declare(strict_types=1);

namespace App\Domain\LegacyImport;

use Illuminate\Support\Str;

/**
 * Member dan akun Google-nya, dengan penggabungan email ganda (keputusan K-11).
 *
 * Untuk setiap email, satu baris menjadi akun utama: yang punya booking lunas terbanyak,
 * lalu yang paling baru diperbarui, lalu ID terkecil. Baris lain tidak diimpor; booking dan
 * akun Google-nya dipindahkan ke akun utama.
 */
final class ImportMembers extends Importer
{
    public function run(ImportContext $context): void
    {
        $donorPasswords = $this->resolveDuplicates($context);
        $countryIds = $context->target->table('countries')->pluck('id')->flip();
        $now = now();
        $social = [];

        $context->legacy->table('member')->orderBy('id')->chunk(2000, function ($members) use ($context, $donorPasswords, $countryIds, $now, &$social): void {
            $rows = [];

            foreach ($members as $row) {
                $id = (int) $row->id;
                $context->report->read('members', 1);

                $primaryId = $context->memberMap[$id];

                if (Str::lower((string) $row->provider) === 'google' && $this->text($row->id_sosial) !== null) {
                    $social[] = ['member_id' => $primaryId, 'provider_user_id' => (string) $row->id_sosial];
                } elseif (Str::lower((string) $row->provider) === 'facebook') {
                    // Login Facebook dihapus (K-06); member terkait memakai reset password.
                    $context->report->skip('member_social_accounts', 'akun Facebook tidak dibawa');
                }

                if ($primaryId !== $id) {
                    $context->report->skip('members', 'email ganda; digabung ke akun utama');
                    $context->report->listed('member_digabung', $id);

                    continue;
                }

                $email = $this->email($row->email);
                $password = strlen((string) $row->password) === 32 ? (string) $row->password : ($donorPasswords[$id] ?? null);
                $joined = $this->date($row->join_date);
                $country = (int) $row->id_country;

                if ($email === null) {
                    $context->report->skip('members', 'tanpa email; diimpor tetapi tidak bisa login');
                }

                $rows[] = [
                    'id' => $id,
                    'email' => $email,
                    'legacy_password' => $password,
                    'first_name' => $this->fit($context, 'members', 'first_name', $row->first_name, 50),
                    'last_name' => $this->fit($context, 'members', 'last_name', $row->last_name, 100),
                    'phone' => $this->fit($context, 'members', 'phone', $row->no_tlp, 20),
                    'country_id' => $countryIds->has($country) ? $country : null,
                    'avatar_url' => $this->text($row->avatar),
                    'accepts_marketing' => $row->subscribe === 'subscribe',
                    // Member lama dianggap sudah terverifikasi; verifikasi email hanya untuk pendaftar baru.
                    'email_verified_at' => $email === null ? null : ($joined ?? $now),
                    'joined_at' => $joined,
                    'created_at' => $joined ?? $now,
                    'updated_at' => $this->timestamp($row->updated_at) ?? $now,
                ];
            }

            // Kolom password tidak ikut di-upsert, jadi password baru member tidak tertimpa impor ulang.
            $this->upsert($context, 'members', $rows);
        });

        $this->socialAccounts($context, $social);
    }

    /**
     * Mengisi peta member lama → akun utama.
     *
     * @return array<int, string> ID akun utama → hash lama dari baris lain, bila akun utama tidak punya password
     */
    private function resolveDuplicates(ImportContext $context): array
    {
        $paid = $context->legacy->table('reservasi')
            ->whereIn('payment_status', ImportContext::LEGACY_PAID_STATUSES)
            ->selectRaw('id_member, COUNT(*) AS total')
            ->groupBy('id_member')
            ->pluck('total', 'id_member');

        $groups = [];

        foreach ($context->legacy->table('member')->orderBy('id')->get(['id', 'email', 'password', 'updated_at']) as $row) {
            $id = (int) $row->id;
            $email = $this->email($row->email);
            $context->memberMap[$id] = $id;

            if ($email !== null) {
                $groups[$email][] = [
                    'id' => $id,
                    'paid' => (int) ($paid[$id] ?? 0),
                    'updated' => (string) $row->updated_at,
                    'password' => strlen((string) $row->password) === 32 ? (string) $row->password : null,
                ];
            }
        }

        $donors = [];

        foreach ($groups as $members) {
            if (count($members) === 1) {
                continue;
            }

            usort($members, static fn (array $a, array $b): int => [$b['paid'], $b['updated'], $a['id']] <=> [$a['paid'], $a['updated'], $b['id']]);

            $primary = $members[0];
            $context->report->listed('email_ganda_akun_utama', $primary['id']);

            foreach ($members as $member) {
                $context->memberMap[$member['id']] = $primary['id'];

                if ($primary['password'] === null && $member['password'] !== null && ! isset($donors[$primary['id']])) {
                    $donors[$primary['id']] = $member['password'];
                }
            }
        }

        return $donors;
    }

    /**
     * Satu akun Google hanya boleh tertaut ke satu member.
     *
     * Bila ID Google yang sama tercatat di beberapa member dengan email berbeda, pemilik akun Google itu
     * tidak bisa dipastikan, dan menautkannya ke salah satu member bisa membuat orang lain masuk ke akun
     * itu. Karena itu tidak ada yang ditautkan (diputuskan 16 November 2026). Saat login lewat Google,
     * akun Google ditautkan ke member yang emailnya sama dengan email yang diverifikasi Google; member
     * lain di kelompok itu masuk dengan email dan password, atau lewat reset password.
     *
     * @param  list<array{member_id: int, provider_user_id: string}>  $accounts
     */
    private function socialAccounts(ImportContext $context, array $accounts): void
    {
        $now = now();
        $membersByAccount = [];

        foreach ($accounts as $account) {
            $context->report->read('member_social_accounts', 1);
            $membersByAccount[$account['provider_user_id']][] = $account['member_id'];
        }

        $rows = [];

        foreach ($membersByAccount as $providerUserId => $memberIds) {
            $members = array_values(array_unique($memberIds));
            $context->report->skip('member_social_accounts', 'akun Google yang sama dari baris yang digabung', count($memberIds) - count($members));

            if (count($members) > 1) {
                $context->report->skip('member_social_accounts', 'ID Google tercatat di beberapa member; tidak ditautkan', count($members));

                foreach ($members as $memberId) {
                    $context->report->listed('google_ganda_tidak_ditautkan', $memberId);
                }

                continue;
            }

            $rows[] = [
                'member_id' => $members[0],
                'provider' => 'google',
                'provider_user_id' => (string) $providerUserId,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->upsert($context, 'member_social_accounts', $rows, ['provider', 'provider_user_id']);
    }

    private function email(mixed $value): ?string
    {
        $value = $this->text($value);

        return $value === null ? null : Str::lower($value);
    }
}
