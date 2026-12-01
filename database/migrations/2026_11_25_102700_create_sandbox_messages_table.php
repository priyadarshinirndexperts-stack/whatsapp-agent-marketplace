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

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sandbox_messages');
    }
};
