<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Nomor dari kolom lama wa_pentugas adalah nomor WhatsApp petugas, bukan kontak tamu. Sistem lama tidak pernah
 * menampilkannya: tombol WhatsApp situsnya memakai nomor ponsel hotel, dan API mobile sengaja tidak membacanya.
 * Nama kolom dibuat tegas supaya nomor ini tidak ikut tampil di situs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotels', function (Blueprint $table): void {
            $table->renameColumn('whatsapp_number', 'staff_whatsapp_number');
        });
    }

    public function down(): void
    {
        Schema::table('hotels', function (Blueprint $table): void {
            $table->renameColumn('staff_whatsapp_number', 'whatsapp_number');
        });
    }
};
