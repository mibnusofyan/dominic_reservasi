<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Domain\Member\Member;
use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Berhenti menerima email promosi (matriks fitur B-11).
 *
 * Tautan sistem lama memuat alamat email dan bisa dipakai untuk siapa pun; tautan baru bertanda tangan dan
 * memuat ID member (Member::unsubscribeUrl). Halaman tautan meminta konfirmasi dengan tombol, karena pemindai
 * keamanan email membuka tautan secara otomatis. POST ke alamat yang sama dikecualikan dari CSRF, supaya
 * berhenti berlangganan sekali klik dari aplikasi email (List-Unsubscribe-Post) juga bisa dipakai saat email
 * massal dibuat (D-05).
 */
final class UnsubscribeController extends Controller
{
    /**
     * Penjelasan untuk tautan sistem lama dan pengunjung tanpa tautan: berhenti berlangganan lewat profil.
     */
    public function info(): View
    {
        return view('member.unsubscribe', ['state' => 'info']);
    }

    public function show(Request $request, string $member): View
    {
        $target = $this->member($request, $member);

        if ($target === null) {
            return view('member.unsubscribe', ['state' => 'invalid']);
        }

        return view('member.unsubscribe', [
            'state' => $target->accepts_marketing ? 'confirm' : 'already',
            'action' => $request->fullUrl(),
        ]);
    }

    public function store(Request $request, string $member): View
    {
        $target = $this->member($request, $member);

        if ($target === null) {
            return view('member.unsubscribe', ['state' => 'invalid']);
        }

        $target->forceFill(['accepts_marketing' => false])->save();

        return view('member.unsubscribe', ['state' => 'done']);
    }

    private function member(Request $request, string $id): ?Member
    {
        if (! $request->hasValidSignature() || ! ctype_digit($id)) {
            return null;
        }

        return Member::query()->find((int) $id);
    }
}
