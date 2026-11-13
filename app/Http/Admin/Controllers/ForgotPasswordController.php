<?php

declare(strict_types=1);

namespace App\Http\Admin\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

final class ForgotPasswordController extends Controller
{
    public const string SENT_MESSAGE = 'Bila email itu terdaftar sebagai staf aktif, tautan untuk mengatur password sudah dikirim.';

    public function create(): View
    {
        return view('admin.auth.forgot-password');
    }

    /**
     * Mengirim tautan pengaturan password. Jawabannya selalu sama, terdaftar atau tidak,
     * supaya halaman ini tidak bisa dipakai untuk menebak email staf.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email'],
        ]);

        Password::broker('staff')->sendResetLink([
            'email' => Str::lower(trim($validated['email'])),
            'is_active' => true,
        ]);

        return back()->with('status', self::SENT_MESSAGE);
    }
}
