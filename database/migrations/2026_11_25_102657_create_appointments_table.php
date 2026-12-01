<?php

use App\Domains\Integrations\Enums\AppointmentStatus;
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
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('installed_agent_id')
                ->nullable()
                ->constrained('installed_agents')
                ->nullOnDelete();
            $table->string('reference_code', 32)->unique();
            $table->string('patient_name');
            $table->string('patient_phone', 32);
            $table->string('service_name');
            $table->date('scheduled_date');
            $table->string('scheduled_time', 16);
            $table->string('status', 32)->default(AppointmentStatus::PendingApproval->value)->index();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'scheduled_date', 'scheduled_time'], 'appointments_slot_idx');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('appointments');
    }
};
