<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use App\Http\Requests\Member\LoginRequest;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Masuk dan keluar untuk member. Halaman masuk tersedia di semua host; di produksi cookie sesi berlaku untuk
 * semua subdomain, jadi masuk di satu situs hotel berarti masuk di semua situs (matriks fitur B-05).
 */
final class LoginController extends Controller
{
    public function create(): View
    {
        return view('member.auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();

        // ID sesi diganti setelah masuk, supaya sesi yang dikenal pihak lain tidak ikut masuk.
        $request->session()->regenerate();

        return redirect()->intended(route('home'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('member')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('home');
    }
}
