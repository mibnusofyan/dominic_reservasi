<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table): void {
            // Nomor tujuan dapat dikosongkan saat retensi isi sementara kunci deduplikasi tetap disimpan minimal 7 hari.
            $table->text('recipient')->nullable()->change();
            $table->string('message_type', 20)->default('text')->after('guest_timestamp');
            $table->unsignedTinyInteger('send_attempts')->default(0)->after('state');
            $table->index('created_at');
        });
        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            $table->index('last_message_at');
        });
        Schema::table('whatsapp_gemini_calls', function (Blueprint $table): void {
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_gemini_calls', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
        });
        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            $table->dropIndex(['last_message_at']);
        });
        DB::table('whatsapp_messages')->whereNull('recipient')->update(['recipient' => '']);
        Schema::table('whatsapp_messages', function (Blueprint $table): void {
            $table->dropIndex(['created_at']);
            $table->dropColumn(['message_type', 'send_attempts']);
            $table->text('recipient')->nullable(false)->change();
        });
    }
};
