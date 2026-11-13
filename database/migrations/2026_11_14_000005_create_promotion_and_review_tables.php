<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('promo_codes', function (Blueprint $table): void {
            $table->id();
            // Kosong = berlaku di semua hotel.
            $table->foreignId('hotel_id')->nullable()->constrained()->cascadeOnDelete();
            // Huruf besar, tanpa spasi.
            $table->string('code', 30)->unique();
            $table->string('description', 191)->nullable();
            $table->string('discount_type', 10);
            // Rupiah atau persen, sesuai discount_type.
            $table->unsignedInteger('discount_value');
            // Batas potongan untuk tipe persen.
            $table->unsignedInteger('max_discount')->nullable();
            $table->unsignedInteger('min_spend')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            // Kosong = tanpa batas. Kuota terpakai dihitung dari booking_discounts, tidak disimpan.
            $table->unsignedInteger('quota')->nullable();
            $table->unsignedTinyInteger('per_member_limit')->default(1);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
        });

        // Aturan diskon tamu berulang, berlaku untuk seluruh grup.
        Schema::create('loyalty_tiers', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('min_paid_stays')->unique();
            $table->unsignedTinyInteger('discount_percent');
            $table->unsignedInteger('max_discount')->nullable();
            $table->boolean('is_active')->default(false);
            $table->timestamps();
        });

        // Potongan yang dipakai sebuah booking; paling banyak satu per tipe.
        Schema::create('booking_discounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('type', 20);
            $table->foreignId('promo_code_id')->nullable()->constrained()->restrictOnDelete();
            // Salinan untuk invoice, misalnya "Kode LEBARAN10".
            $table->string('label', 100);
            $table->unsignedInteger('amount');
            $table->timestamps();
            $table->unique(['booking_id', 'type']);
        });

        // Ulasan per hotel, satu per booking.
        Schema::create('reviews', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->string('status', 20);
            $table->text('reply')->nullable();
            $table->foreignId('replied_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamp('replied_at')->nullable();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->index(['hotel_id', 'status']);
        });
    }

    public function down(): void
    {
        foreach (['reviews', 'booking_discounts', 'loyalty_tiers', 'promo_codes'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
