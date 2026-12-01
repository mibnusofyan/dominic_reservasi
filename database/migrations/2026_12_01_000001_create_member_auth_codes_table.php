<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Kode 6 digit yang dikirim ke email member lewat aplikasi mobile: pendaftaran, reset password, dan verifikasi email
| (docs/mobile/KONTRAK-API.md §4.4.4). Tabel milik API mobile; tabel inti tidak berubah (keputusan M-02).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('member_auth_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('purpose', 20);
            // Huruf kecil. Disimpan walaupun member tidak ada, supaya jawaban dan jeda kirim ulang sama untuk semua email.
            $table->string('email', 150);
            $table->foreignId('member_id')->nullable()->constrained()->cascadeOnDelete();
            // HMAC kode dengan APP_KEY; kode sendiri tidak pernah disimpan.
            $table->char('code_hash', 64);
            // Data pendaftaran yang berlaku bila kodenya dibuktikan (hash password), terenkripsi.
            $table->text('payload')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['email', 'purpose']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('member_auth_codes');
    }
};
