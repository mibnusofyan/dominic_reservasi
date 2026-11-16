<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Member\Member;
use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Verifikasi email member baru (matriks fitur B-01; tidak untuk login Google).
 *
 * Tautan verifikasi bisa dibuka tanpa masuk lebih dulu, tetapi tidak membuat member masuk: setelah email
 * terverifikasi, member diarahkan ke halaman masuk. Member yang belum memverifikasi email tetap bisa masuk;
 * kewajiban verifikasi sebelum booking diterapkan bersama checkout (Fase 5).
 */
final class VerifyEmailController extends Controller
{
    public function verify(Request $request, string $id, string $hash): RedirectResponse
    {
        $member = ctype_digit($id) ? Member::query()->find((int) $id) : null;

        if (! $request->hasValidSignature()
            || $member === null
            || ! hash_equals(sha1((string) $member->getEmailForVerification()), $hash)) {
            return redirect()->route(Auth::guard('member')->check() ? 'home' : 'login')
                ->with('verification_status', __('site.verify.invalid'));
        }

        if (! $member->hasVerifiedEmail()) {
            $member->markEmailAsVerified();
            event(new Verified($member));
        }

        $signedIn = Auth::guard('member')->id() === $member->id;

        return redirect()->route($signedIn ? 'home' : 'login')
            ->with('verification_status', __($signedIn ? 'site.verify.done' : 'site.verify.done_login'));
    }

    /**
     * Mengirim ulang tautan verifikasi untuk member yang sedang masuk.
     */
    public function resend(Request $request): RedirectResponse
    {
        /** @var Member $member */
        $member = $request->user('member');

        if ($member->hasVerifiedEmail()) {
            return back()->with('verification_status', __('site.verify.already'));
        }

        $member->sendEmailVerificationNotification();

        return back()->with('verification_status', __('site.verify.resent'));
    }
}
