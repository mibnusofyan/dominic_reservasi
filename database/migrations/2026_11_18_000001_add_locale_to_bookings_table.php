<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            // Bahasa yang dipakai tamu saat memesan. Email lunas dan kedaluwarsa dikirim belakangan oleh proses
            // terjadwal, saat bahasa pilihan tamu tidak lagi diketahui. Kosong untuk booking lama.
            $table->string('locale', 5)->nullable()->after('source');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn('locale');
        });
    }
};
