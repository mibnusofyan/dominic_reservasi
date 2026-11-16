<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Member\Country;
use App\Domain\Member\Member;
use App\Http\Controllers\Controller;
use App\Http\Requests\Member\UpdateProfileRequest;
use App\Notifications\MemberConfirmEmailChange;
use App\Notifications\MemberEmailChanged;
use App\Notifications\MemberEmailInUse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

/**
 * Profil member (matriks fitur B-07). Semua aksi memakai member yang sedang masuk; tidak ada ID di alamat,
 * jadi member tidak bisa membuka atau mengubah profil member lain.
 */
final class ProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $member = $this->member($request);

        return view('member.profile', [
            'member' => $member,
            'countries' => Country::query()->orderBy('name')->get(['id', 'name']),
            // Member lama yang negaranya kosong mendapat pilihan awal yang sama dengan form pendaftaran.
            'countryId' => $member->country_id ?? Country::query()->where('iso2', 'ID')->value('id'),
            'hasPassword' => $this->hasPassword($member),
            'linkedToGoogle' => $member->socialAccounts()->where('provider', 'google')->exists(),
        ]);
    }

    public function update(UpdateProfileRequest $request): RedirectResponse
    {
        /** @var array{first_name: string, last_name: ?string, phone: ?string, country_id: int|string, accepts_marketing?: bool|string|null} $data */
        $data = $request->validated();

        $this->member($request)->forceFill([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'phone' => $data['phone'],
            'country_id' => (int) $data['country_id'],
            'accepts_marketing' => (bool) ($data['accepts_marketing'] ?? false),
        ])->save();

        return redirect()->route('profile.edit')->with('profile_status', __('site.profile.saved'));
    }

    /**
     * Mengganti password, atau membuat password pertama bagi member yang selama ini hanya masuk lewat Google.
     *
     * @throws ValidationException
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $member = $this->member($request);
        $hasPassword = $this->hasPassword($member);

        $validated = $request->validate([
            'current_password' => $hasPassword ? ['required', 'string'] : ['nullable'],
            'password' => ['required', 'confirmed', Password::min(Member::MIN_PASSWORD_LENGTH)],
        ]);

        if ($hasPassword) {
            $this->ensurePasswordMatches($member, 'current_password', (string) $validated['current_password']);
        }

        $member->forceFill([
            'password' => $validated['password'],
            'legacy_password' => null,
            // Token "ingat saya" diganti, sehingga perangkat lain yang masih diingat ikut keluar.
            'remember_token' => Str::random(60),
        ])->save();

        return redirect()->route('profile.edit')->with('password_status', __('site.profile.password_saved'));
    }

    /**
     * Meminta penggantian email. Email baru baru dipakai setelah tautan yang dikirim ke alamat itu dibuka.
     *
     * Jawabannya sama untuk alamat baru dan alamat yang sudah terdaftar, seperti halaman pendaftaran, supaya form
     * ini tidak bisa dipakai menebak email member: alamat baru menerima tautan konfirmasi; pemilik alamat yang
     * sudah terdaftar menerima pemberitahuan; alamat milik akun yang sudah dihapus tidak dikirimi apa pun.
     *
     * @throws ValidationException
     */
    public function requestEmailChange(Request $request): RedirectResponse
    {
        $member = $this->member($request);
        $hasPassword = $this->hasPassword($member);
        $request->merge(['new_email' => strtolower(trim($request->string('new_email')->toString()))]);

        $validated = $request->validate([
            'new_email' => ['required', 'string', 'email', 'max:150', Rule::notIn([(string) $member->email])],
            'email_password' => $hasPassword ? ['required', 'string'] : ['nullable'],
        ], [
            'new_email.not_in' => __('site.profile.email_same'),
        ]);

        if ($hasPassword) {
            $this->ensurePasswordMatches($member, 'email_password', (string) $validated['email_password']);
        }

        $newEmail = (string) $validated['new_email'];
        $owner = Member::query()->withTrashed()->where('email', $newEmail)->first();

        if ($owner === null) {
            $url = URL::temporarySignedRoute(
                'profile.email.confirm',
                now()->addMinutes((int) config('auth.verification.expire', 60)),
                ['member' => $member->getKey(), 'email' => $newEmail, 'current' => sha1((string) $member->email)],
            );

            Notification::route('mail', $newEmail)->notify((new MemberConfirmEmailChange($url))->locale(app()->getLocale()));
        } elseif (! $owner->trashed()) {
            $owner->notify((new MemberEmailInUse(route('login')))->locale(app()->getLocale()));
        }

        return redirect()->route('profile.edit')->with('email_status', __('site.profile.email_sent', ['email' => $newEmail]));
    }

    /**
     * Tautan dari email baru. Bisa dibuka tanpa masuk; tautan memuat hash email lama, jadi tidak berlaku lagi bila
     * email sudah berganti lewat jalan lain. Alamat lama diberi tahu setelah penggantian.
     */
    public function confirmEmailChange(Request $request, string $member): RedirectResponse
    {
        $target = ctype_digit($member) ? Member::query()->find((int) $member) : null;
        $newEmail = strtolower(trim($request->string('email')->toString()));
        $signedInId = Auth::guard('member')->id();
        // Halaman masuk mengalihkan member yang sedang masuk ke beranda, dan pesan akan hilang di pengalihan kedua.
        $back = match (true) {
            $signedInId === null => route('login'),
            $signedInId === $target?->id => route('profile.edit'),
            default => route('home'),
        };

        if (! $request->hasValidSignature()
            || $target === null
            || $newEmail === ''
            || ! hash_equals(sha1((string) $target->email), $request->string('current')->toString())) {
            return redirect()->to($back)->with('verification_status', __('site.profile.email_invalid'));
        }

        if (Member::query()->withTrashed()->where('email', $newEmail)->exists()) {
            return redirect()->to($back)->with('verification_status', __('site.profile.email_taken'));
        }

        $oldEmail = $target->email;
        $target->forceFill(['email' => $newEmail, 'email_verified_at' => now()])->save();

        if ($oldEmail !== null) {
            Notification::route('mail', $oldEmail)->notify((new MemberEmailChanged($newEmail))->locale(app()->getLocale()));
        }

        return redirect()->to($back)->with('verification_status', __('site.profile.email_changed', ['email' => $newEmail]));
    }

    private function member(Request $request): Member
    {
        /** @var Member $member */
        $member = $request->user('member');

        return $member;
    }

    /**
     * Member yang hanya masuk lewat Google tidak punya password; member lama yang belum pernah masuk dengan
     * password masih menyimpan MD5-nya.
     */
    private function hasPassword(Member $member): bool
    {
        return $member->password !== null || $member->legacy_password !== null;
    }

    /**
     * Memeriksa password saat ini lewat penyedia akun member, yang juga menerima MD5 dari sistem lama.
     *
     * @throws ValidationException
     */
    private function ensurePasswordMatches(Member $member, string $field, string $password): void
    {
        $provider = Auth::createUserProvider('members');

        if ($provider === null || ! $provider->validateCredentials($member, ['password' => $password])) {
            throw ValidationException::withMessages([$field => __('site.profile.current_password_wrong')]);
        }
    }
}
