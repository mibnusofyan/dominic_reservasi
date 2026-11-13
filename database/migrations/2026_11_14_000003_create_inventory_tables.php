<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Satu baris per kamar per malam. "allotment" adalah jatah yang dijual malam itu;
        // sisa dihitung dari jatah dikurangi booking_nights milik booking pending atau paid.
        Schema::create('room_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('allotment');
            $table->timestamps();
            $table->unique(['room_id', 'date']);
        });

        // Satu baris per hotel per malam.
        Schema::create('extrabed_rates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('price');
            $table->unsignedSmallInteger('allotment');
            $table->timestamps();
            $table->unique(['hotel_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('extrabed_rates');
        Schema::dropIfExists('room_rates');
    }
};
