<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Kata sandi situs di luar produksi, untuk staging yang memuat salinan data produksi (config/site.php, site.access).
 * Bila diatur, setiap halaman di grup web, baik situs publik maupun panel admin di host mana pun, baru terbuka setelah
 * browser mengirim nama pengguna dan kata sandi yang cocok lewat HTTP Basic. Pemeriksaan ini dipasang paling awal di
 * grup web, sebelum sesi dibuka dan hotel dicari, jadi request tanpa kata sandi tidak membuat sesi dan tidak membaca
 * database.
 *
 * Notifikasi Doku dan /up berada di luar grup web, jadi tetap bisa diakses tanpa kata sandi. Berkas statis (gambar,
 * CSS, JS) dilayani web server tanpa melewati aplikasi, jadi tidak ikut terlindung. Di produksi pemeriksaan ini tidak
 * pernah berjalan.
 *
 * Bila hanya salah satu isian yang terisi, semua request ditolak: salah atur seperti itu tidak boleh membuat staging
 * terbuka tanpa disadari.
 */
final class RequireSitePassword
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = (string) config('site.access.user');
        $password = (string) config('site.access.password');

        if (app()->isProduction() || ($user === '' && $password === '')) {
            return $next($request);
        }

        if ($user !== '' && $password !== '' && $this->matches($request, $user, $password)) {
            return $next($request);
        }

        return response('Situs ini memerlukan nama pengguna dan kata sandi.', 401, [
            'WWW-Authenticate' => 'Basic realm="Dominic Groups", charset="UTF-8"',
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }

    private function matches(Request $request, string $user, string $password): bool
    {
        // Nama pengguna dan kata sandi selalu dibandingkan keduanya, dengan waktu yang tidak bergantung pada isinya.
        $userMatches = hash_equals($user, (string) $request->getUser());
        $passwordMatches = hash_equals($password, (string) $request->getPassword());

        return $userMatches && $passwordMatches;
    }
}
