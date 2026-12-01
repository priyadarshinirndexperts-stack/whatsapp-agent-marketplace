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
        Schema::create('agent_task_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('task_run_id')->constrained('agent_task_runs')->cascadeOnDelete();
            $table->string('step_key', 64);
            $table->string('status', 32);
            $table->json('request_payload')->nullable();
            $table->json('confirmation_payload')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_task_steps');
    }
};
