<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // country_id dan tabel akun sosial ditambahkan bersama tabel yang dirujuknya (Fase 2 dan Fase 4).
        Schema::create('members', function (Blueprint $table): void {
            $table->id();
            // Huruf kecil, tanpa spasi. Kosong hanya untuk member lama tanpa email.
            $table->string('email', 150)->nullable()->unique();
            // Kosong untuk akun yang hanya login sosial.
            $table->string('password')->nullable();
            // MD5 dari sistem lama; dikosongkan setelah login pertama.
            $table->char('legacy_password', 32)->nullable();
            $table->string('first_name', 50)->nullable();
            $table->string('last_name', 100)->nullable();
            $table->string('phone', 20)->nullable();
            $table->text('avatar_url')->nullable();
            $table->boolean('accepts_marketing')->default(false);
            $table->timestamp('email_verified_at')->nullable();
            $table->date('joined_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('member_password_reset_tokens', function (Blueprint $table): void {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_password_reset_tokens');
        Schema::dropIfExists('members');
    }
};
