<?php

use App\Domains\AgentRuntime\Enums\TaskRunStatus;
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
        Schema::create('agent_task_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('installed_agent_id')->constrained('installed_agents')->cascadeOnDelete();
            $table->string('session_id', 64)->index();
            $table->string('contact_phone', 32)->nullable();
            $table->string('task_key', 64)->index();
            $table->string('status', 32)->default(TaskRunStatus::InProgress->value)->index();
            $table->json('collected_data')->nullable();
            $table->string('verified_external_ref', 64)->nullable();
            $table->text('outcome_summary')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_task_runs');
    }
};
