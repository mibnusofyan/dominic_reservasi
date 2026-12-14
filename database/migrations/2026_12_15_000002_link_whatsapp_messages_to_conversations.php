<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Balasan kini disusun mesin percakapan untuk setiap pesan, bukan hanya pada mode demo Gemini.
        Schema::table('whatsapp_messages', fn (Blueprint $table) => $table->renameColumn('demo_reply', 'reply_text'));
        Schema::table('whatsapp_messages', function (Blueprint $table): void {
            $table->foreignId('conversation_id')->nullable()->after('hotel_id')->constrained('whatsapp_conversations')->nullOnDelete();
            $table->text('inbound_text')->nullable()->after('guest_timestamp'); // Dienkripsi model; dihapus begitu balasan disusun.
            $table->string('reply_action', 30)->nullable()->after('reply_text');
        });
    }

    public function down(): void
    {
        Schema::table('whatsapp_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('conversation_id');
            $table->dropColumn(['inbound_text', 'reply_action']);
        });
        Schema::table('whatsapp_messages', fn (Blueprint $table) => $table->renameColumn('reply_text', 'demo_reply'));
    }
};
