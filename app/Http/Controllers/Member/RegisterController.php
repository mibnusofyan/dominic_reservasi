<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Member\Country;
use App\Domain\Member\Member;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\RegisterRequest;
use App\Notifications\MemberAlreadyRegistered;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;

/**
 * Pendaftaran member dengan email (matriks fitur B-01).
 *
 * Jawaban halaman ini sama untuk email baru dan email yang sudah terdaftar, supaya tidak bisa dipakai menebak
 * email member, seperti halaman masuk dan lupa password:
 * - email baru: akun dibuat dan tautan verifikasi dikirim;
 * - email terdaftar yang sudah terverifikasi: pemiliknya menerima email berisi tautan masuk dan lupa password;
 * - email terdaftar yang belum terverifikasi: tautan verifikasi dikirim ulang; password tidak diubah;
 * - email milik akun yang sudah dihapus: tidak ada yang dikirim.
 * Member tidak langsung masuk setelah mendaftar, karena itu akan membedakan kedua jawaban.
 */
final class RegisterController extends Controller
{
    public function create(): View
    {
        return view('member.auth.register', [
            'countries' => Country::query()->orderBy('name')->get(['id', 'name']),
            'defaultCountryId' => Country::query()->where('iso2', 'ID')->value('id'),
        ]);
    }

    public function store(RegisterRequest $request): RedirectResponse
    {
        /** @var array{first_name: string, last_name: ?string, email: string, phone: ?string, country_id: int|string, password: string, accepts_marketing?: bool|string|null} $data */
        $data = $request->validated();

        // Password di-hash di setiap jalur, supaya lama prosesnya tidak membedakan email baru dan email terdaftar.
        $hash = Hash::make($data['password']);

        $existing = Member::query()->withTrashed()->where('email', $data['email'])->first();

        if ($existing === null) {
            $member = Member::query()->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'country_id' => (int) $data['country_id'],
                'password' => $hash,
                'accepts_marketing' => (bool) ($data['accepts_marketing'] ?? false),
                'joined_at' => today(),
            ]);
            $member->sendEmailVerificationNotification();
        } elseif (! $existing->trashed()) {
            $existing->hasVerifiedEmail()
                ? $existing->notify((new MemberAlreadyRegistered(route('login'), route('password.request')))->locale(app()->getLocale()))
                : $existing->sendEmailVerificationNotification();
        }

        return redirect()->route('register.sent')->with('registered_email', $data['email']);
    }

    public function sent(): View
    {
        return view('member.auth.register-sent', [
            'email' => session('registered_email'),
        ]);
    }
}
