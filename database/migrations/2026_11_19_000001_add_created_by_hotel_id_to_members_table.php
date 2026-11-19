<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            // Hotel yang stafnya menambahkan member ini di panel admin (matriks fitur E-20). Staf hotel hanya melihat
            // tamu yang pernah booking di hotelnya (E-19); kolom ini membuat member yang baru ditambahkan tetap
            // terlihat oleh hotel itu sebelum booking pertamanya. Kosong untuk member yang mendaftar sendiri.
            $table->foreignId('created_by_hotel_id')->nullable()->after('joined_at')->constrained('hotels')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('members', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('created_by_hotel_id');
        });
    }
};
