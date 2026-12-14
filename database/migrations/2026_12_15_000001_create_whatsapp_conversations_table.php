<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_conversations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_id')->constrained();
            $table->string('phone_number_id', 32);
            // HMAC pengirim dengan kunci aplikasi; nomor atau identitas Meta tamu tidak disimpan di tabel ini.
            $table->char('sender_hash', 64)->charset('ascii')->collation('ascii_bin');
            $table->string('business_phone', 20)->nullable(); // Nomor tampilan bot dari Meta, untuk mencegah tautan admin melingkar.
            $table->string('stage', 20)->default('menu');
            $table->json('slots')->nullable();
            $table->unsignedBigInteger('last_message_at')->nullable();
            $table->timestamps();
            $table->unique(['phone_number_id', 'sender_hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_conversations');
    }
};
