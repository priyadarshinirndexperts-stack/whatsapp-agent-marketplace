<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('conversations')->cascadeOnDelete();
            $table->string('wamid', 128)->nullable()->unique();
            $table->string('direction', 16);
            $table->string('sender_type', 16);
            $table->foreignId('sender_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->string('type', 32)->default('text');
            $table->text('body');
            $table->json('payload')->nullable();
            $table->string('delivery_status', 32)->nullable();
            $table->timestamps();

            $table->index(['conversation_id', 'created_at'], 'messages_conv_created_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('messages');
    }
};
