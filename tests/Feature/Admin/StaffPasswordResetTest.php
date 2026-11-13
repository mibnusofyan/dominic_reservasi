<?php

declare(strict_types=1);

use App\Domain\Member\Member;
use App\Domain\Staff\Staff;
use App\Http\Admin\Controllers\ForgotPasswordController;
use App\Notifications\StaffResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;

beforeEach(function (): void {
    config(['tenancy.landing_hosts' => ['localhost']]);
    Notification::fake();
});

it('mengirim tautan ke staf aktif', function (): void {
    $staff = Staff::factory()->create(['email' => 'rina@example.com']);

    $this->post('/admin/forgot-password', ['email' => ' Rina@Example.com'])
        ->assertSessionHas('status', ForgotPasswordController::SENT_MESSAGE);

    Notification::assertSentTo($staff, StaffResetPassword::class, function (StaffResetPassword $notification) use ($staff): bool {
        $url = $notification->toMail($staff)->actionUrl;

        return str_contains($url, '/admin/reset-password/'.$notification->token)
            && str_contains($url, 'email=rina%40example.com');
    });
});

it('memberi jawaban yang sama untuk email yang tidak terdaftar, staf nonaktif, dan member', function (): void {
    Staff::factory()->inactive()->create(['email' => 'nonaktif@example.com']);
    Member::factory()->create(['email' => 'tamu@example.com']);

    foreach (['tidak-ada@example.com', 'nonaktif@example.com', 'tamu@example.com'] as $email) {
        $this->post('/admin/forgot-password', ['email' => $email])
            ->assertSessionHas('status', ForgotPasswordController::SENT_MESSAGE)
            ->assertSessionHasNoErrors();
    }

    Notification::assertNothingSent();
});

it('mengatur password staf yang belum punya password', function (): void {
    $staff = Staff::factory()->withoutPassword()->create(['email' => 'rina@example.com']);
    $token = Password::broker('staff')->createToken($staff);

    $this->get('/admin/reset-password/'.$token.'?email=rina@example.com')
        ->assertOk()
        ->assertSee('rina@example.com');

    $this->post('/admin/reset-password', [
        'token' => $token,
        'email' => 'rina@example.com',
        'password' => 'kata-sandi-baru',
        'password_confirmation' => 'kata-sandi-baru',
    ])->assertRedirect(route('admin.login'));

    expect(Hash::check('kata-sandi-baru', (string) $staff->refresh()->getAuthPassword()))->toBeTrue();

    $this->post('/admin/login', ['email' => 'rina@example.com', 'password' => 'kata-sandi-baru'])
        ->assertRedirect(route('admin.dashboard'));
});

it('menolak token yang salah dan token yang sudah dipakai', function (): void {
    $staff = Staff::factory()->create(['email' => 'rina@example.com', 'password' => 'password-lama']);
    $token = Password::broker('staff')->createToken($staff);

    $payload = [
        'email' => 'rina@example.com',
        'password' => 'kata-sandi-baru',
        'password_confirmation' => 'kata-sandi-baru',
    ];

    $this->post('/admin/reset-password', ['token' => 'token-salah'] + $payload)->assertSessionHasErrors('email');
    expect(Hash::check('password-lama', (string) $staff->refresh()->getAuthPassword()))->toBeTrue();

    $this->post('/admin/reset-password', ['token' => $token] + $payload)->assertRedirect(route('admin.login'));
    $this->post('/admin/reset-password', ['token' => $token] + $payload)->assertSessionHasErrors('email');
});

it('menolak password yang terlalu pendek atau tidak sama', function (): void {
    $staff = Staff::factory()->create(['email' => 'rina@example.com']);
    $token = Password::broker('staff')->createToken($staff);

    $this->post('/admin/reset-password', [
        'token' => $token, 'email' => 'rina@example.com', 'password' => 'pendek', 'password_confirmation' => 'pendek',
    ])->assertSessionHasErrors('password');

    $this->post('/admin/reset-password', [
        'token' => $token, 'email' => 'rina@example.com', 'password' => 'kata-sandi-baru', 'password_confirmation' => 'lain-lagi-123',
    ])->assertSessionHasErrors('password');
});

it('tidak mengatur password staf nonaktif', function (): void {
    $staff = Staff::factory()->inactive()->create(['email' => 'rina@example.com', 'password' => 'password-lama']);
    $token = Password::broker('staff')->createToken($staff);

    $this->post('/admin/reset-password', [
        'token' => $token,
        'email' => 'rina@example.com',
        'password' => 'kata-sandi-baru',
        'password_confirmation' => 'kata-sandi-baru',
    ])->assertSessionHasErrors('email');

    expect(Hash::check('password-lama', (string) $staff->refresh()->getAuthPassword()))->toBeTrue();
});
