<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Data acuan, diisi seeder.
        Schema::create('countries', function (Blueprint $table): void {
            $table->id();
            $table->char('iso2', 2)->unique();
            $table->char('iso3', 3)->nullable();
            $table->string('name', 80);
            $table->string('phone_code', 5);
            $table->timestamps();
        });

        Schema::table('members', function (Blueprint $table): void {
            $table->foreignId('country_id')->nullable()->after('phone')->constrained()->nullOnDelete();
        });

        Schema::create('member_social_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('member_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('provider_user_id', 191);
            $table->timestamps();
            $table->unique(['provider', 'provider_user_id']);
        });

        // Satu baris per hotel. Teks dua bahasa disimpan sebagai JSON: {"id": "...", "en": "..."}.
        Schema::create('hotel_contents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_id')->unique()->constrained()->cascadeOnDelete();
            $table->json('overview_title')->nullable();
            $table->json('overview_description')->nullable();
            $table->json('section_titles')->nullable();
            $table->timestamps();
        });

        Schema::create('sliders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('hotel_id')->constrained()->cascadeOnDelete();
            $table->json('title')->nullable();
            $table->json('description')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sliders');
        Schema::dropIfExists('hotel_contents');
        Schema::dropIfExists('member_social_accounts');

        Schema::table('members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('country_id');
        });

        Schema::dropIfExists('countries');
    }
};
