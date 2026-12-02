<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Header Idempotency-Key API mobile (docs/mobile/KONTRAK-API.md §5.3): permintaan yang dikirim ulang dengan kunci dan isi
| yang sama mendapat jawaban pertama, bukan booking kedua. Tabel milik API mobile; tabel inti tidak berubah (keputusan
| M-02). Baris dihapus model:prune setelah 24 jam.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('api_idempotency_keys', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            // Metode dan nama route, misalnya "POST mobile.bookings.store".
            $table->string('endpoint', 50);
            // SHA-256 dari endpoint dan isi permintaan yang kuncinya diurutkan.
            $table->char('request_hash', 64);
            $table->string('state', 20);
            $table->unsignedSmallInteger('response_code')->nullable();
            // Jawaban pertama apa adanya, supaya kiriman ulang sama persis sampai tipe nilainya ({} tetap {}).
            $table->longText('response_body')->nullable();
            $table->timestamps();

            $table->unique(['member_id', 'key']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_idempotency_keys');
    }
};
