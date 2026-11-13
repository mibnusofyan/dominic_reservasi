<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Booking tidak pernah dihapus, jadi kunci asingnya menolak penghapusan induk.
        Schema::create('bookings', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 20)->unique();
            $table->foreignId('hotel_id')->constrained()->restrictOnDelete();
            $table->foreignId('member_id')->constrained()->restrictOnDelete();
            $table->string('source', 10);
            $table->string('status', 20);
            $table->date('check_in_date');
            $table->date('check_out_date');
            $table->unsignedSmallInteger('guest_count');
            // Salinan saat booking, supaya invoice tidak berubah bila member mengubah profil.
            $table->string('guest_name', 150);
            $table->string('guest_email', 150)->nullable();
            $table->string('guest_phone', 20)->nullable();
            $table->unsignedInteger('room_subtotal');
            $table->unsignedTinyInteger('extrabed_quantity')->default(0);
            $table->unsignedInteger('extrabed_total')->default(0);
            $table->unsignedInteger('discount_total')->default(0);
            // room_subtotal + extrabed_total − discount_total
            $table->unsignedInteger('total');
            // Biaya admin; tagihan = total + payment_fee.
            $table->unsignedInteger('payment_fee')->default(0);
            $table->timestamp('review_invited_at')->nullable();
            $table->string('pickup_point', 20)->nullable();
            $table->text('special_request')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('staff')->nullOnDelete();
            $table->timestamps();
            $table->index(['hotel_id', 'check_in_date']);
            $table->index(['status', 'expires_at']);
        });

        Schema::create('booking_rooms', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->string('room_name', 80);
            $table->string('bed_type', 20);
            $table->unsignedTinyInteger('quantity');
            $table->unsignedInteger('subtotal');
            $table->timestamps();
        });

        // Satu baris per kamar per malam; dasar perhitungan kamar terjual.
        Schema::create('booking_nights', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->foreignId('booking_room_id')->constrained()->restrictOnDelete();
            $table->foreignId('room_id')->constrained()->restrictOnDelete();
            $table->date('date');
            $table->unsignedTinyInteger('quantity');
            // Kosong untuk booking lama: rinciannya tidak ada.
            $table->unsignedInteger('unit_price')->nullable();
            $table->timestamps();
            $table->unique(['booking_room_id', 'date']);
            $table->index(['room_id', 'date']);
        });

        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('booking_id')->constrained()->restrictOnDelete();
            $table->string('gateway', 20);
            // Dikirim ke Doku. Kosong untuk booking lama tanpa nomor transaksi.
            $table->string('invoice_number', 64)->nullable()->unique();
            $table->unsignedInteger('amount');
            $table->string('status', 20);
            $table->string('method', 50)->nullable();
            $table->text('checkout_url')->nullable();
            $table->string('gateway_reference', 191)->nullable();
            // Nominal dari Doku; dicocokkan dengan amount sebelum booking dianggap lunas.
            $table->unsignedInteger('paid_amount')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
        });

        // Dibersihkan otomatis setelah masa retensi. Tidak memuat data pribadi.
        Schema::create('payment_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('payment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type', 20);
            $table->json('request')->nullable();
            $table->json('response')->nullable();
            $table->smallInteger('http_status')->nullable();
            $table->timestamps();
            $table->index('created_at');
        });

        Schema::create('payment_accounts', function (Blueprint $table): void {
            $table->id();
            $table->string('gateway', 20);
            // Kosong = berlaku untuk semua hotel.
            $table->foreignId('hotel_id')->nullable()->constrained()->cascadeOnDelete();
            // Dua kolom berikut disimpan terenkripsi.
            $table->text('client_id');
            $table->text('secret_key');
            $table->unsignedInteger('fee')->default(0);
            $table->unsignedSmallInteger('due_minutes');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['payment_accounts', 'payment_logs', 'payments', 'booking_nights', 'booking_rooms', 'bookings'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
