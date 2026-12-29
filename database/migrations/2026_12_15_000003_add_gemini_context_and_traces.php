<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            // Beberapa giliran terakhir untuk konteks Gemini, terenkripsi; teks berdata pribadi sudah diganti penanda.
            $table->text('history')->nullable()->after('slots');
        });
        Schema::create('whatsapp_gemini_calls', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('message_id')->unique()->constrained('whatsapp_messages')->cascadeOnDelete();
            $table->string('model', 60);
            $table->string('model_version', 80)->nullable(); // modelVersion dari respons Gemini.
            $table->string('prompt', 40);
            $table->string('tools', 40);
            $table->string('status', 30);
            $table->string('function', 30)->nullable();
            $table->json('args')->nullable(); // Argumen fungsi yang lolos validasi: ID topik, tanggal, jumlah, isian.
            $table->unsignedTinyInteger('requests');
            $table->unsignedInteger('prompt_tokens');
            $table->unsignedInteger('output_tokens');
            $table->unsignedInteger('total_tokens');
            $table->unsignedInteger('elapsed_ms');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_gemini_calls');
        Schema::table('whatsapp_conversations', function (Blueprint $table): void {
            $table->dropColumn('history');
        });
    }
};
