<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove the table used by the test chat, which no longer exists.
     */
    public function up(): void
    {
        Schema::dropIfExists('sandbox_messages');
    }

    /**
     * Recreate the empty table. Deleted test messages cannot be restored.
     */
    public function down(): void
    {
        Schema::create('sandbox_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('installed_agent_id')->constrained('installed_agents')->cascadeOnDelete();
            $table->string('session_id', 64)->index();
            $table->string('sender', 16);
            $table->text('body');
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }
};
