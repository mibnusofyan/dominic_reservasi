<?php

declare(strict_types=1);

namespace App\Http\Controllers\Member;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final class ForgotPasswordController extends Controller
{
    public function create(): View
    {
        return view('member.auth.forgot-password');
    }

    /**
     * Mengirim tautan pengaturan password. Jawabannya selalu sama, terdaftar atau tidak, dan juga saat
     * permintaan untuk email yang sama terlalu cepat diulang, supaya halaman ini tidak bisa dipakai untuk
     * menebak email member. Member yang selama ini hanya masuk lewat Google atau Facebook memakai halaman
     * ini untuk membuat password pertamanya.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        Password::broker('members')->sendResetLink([
            'email' => Str::lower(trim($validated['email'])),
        ]);

        return back()->with('status', __('site.password_reset.sent'));
    }
}
