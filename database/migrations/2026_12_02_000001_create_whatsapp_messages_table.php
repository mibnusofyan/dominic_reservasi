<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_id')->constrained();
            $table->string('phone_number_id', 32);
            $table->string('inbound_id')->charset('ascii')->collation('ascii_bin');
            $table->string('outbound_id')->charset('ascii')->collation('ascii_bin')->nullable();
            $table->text('recipient'); // Dienkripsi oleh model, hanya dipakai untuk membalas.
            $table->unsignedBigInteger('guest_timestamp');
            $table->string('state', 20)->default('pending');
            $table->string('failure_code', 40)->nullable();
            $table->timestamps();
            $table->unique(['phone_number_id', 'inbound_id']);
            $table->unique(['phone_number_id', 'outbound_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_messages');
    }
};
