<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            // Akun Doku yang membuat tagihan, supaya cek statusnya memakai kredensial yang sama walau akun hotel berubah
            // kemudian. Kosong untuk tagihan lama, pembayaran tiruan, dan tagihan sandbox dengan kredensial dari .env.
            $table->foreignId('payment_account_id')->nullable()->after('gateway')->constrained('payment_accounts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('payment_account_id');
        });
    }
};
