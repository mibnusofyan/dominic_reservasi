<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('hotels', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 10)->unique();
            $table->string('name', 150);
            $table->text('description')->nullable();
            $table->text('address')->nullable();
            $table->string('email', 150)->nullable();
            $table->string('reservation_email', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('mobile_phone', 30)->nullable();
            $table->string('whatsapp_number', 30)->nullable();
            $table->text('maps_url')->nullable();
            $table->json('social_links')->nullable();
            $table->unsignedInteger('extrabed_default_price')->nullable();
            $table->unsignedSmallInteger('extrabed_default_allotment')->nullable();
            $table->boolean('offers_pickup')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('hotel_domains', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->string('host', 191)->unique();
            $table->boolean('is_primary')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('hotel_domains');
        Schema::dropIfExists('hotels');
    }
};
