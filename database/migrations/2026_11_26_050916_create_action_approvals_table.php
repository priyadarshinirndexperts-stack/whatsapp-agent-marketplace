<?php

use App\Domains\Inbox\Enums\ApprovalStatus;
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
        Schema::create('action_approvals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('conversation_id')
                ->nullable()
                ->constrained('conversations')
                ->nullOnDelete();
            $table->foreignId('installed_agent_id')
                ->nullable()
                ->constrained('installed_agents')
                ->nullOnDelete();
            $table->foreignId('task_run_id')
                ->nullable()
                ->constrained('agent_task_runs')
                ->nullOnDelete();
            $table->foreignId('appointment_id')
                ->nullable()
                ->constrained('appointments')
                ->nullOnDelete();
            $table->string('action_type', 64);
            $table->string('summary');
            $table->json('payload');
            $table->string('status', 24)->default(ApprovalStatus::Pending->value);
            $table->foreignId('reviewed_by')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'status'], 'action_approvals_biz_status_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('action_approvals');
    }
};
