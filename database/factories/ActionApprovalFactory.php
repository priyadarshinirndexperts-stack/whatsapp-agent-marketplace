<?php

namespace Database\Factories;

use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Inbox\Models\ActionApproval;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ActionApproval>
 */
class ActionApprovalFactory extends Factory
{
    protected $model = ActionApproval::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'conversation_id' => null,
            'installed_agent_id' => null,
            'task_run_id' => null,
            'appointment_id' => null,
            'action_type' => 'confirm_appointment',
            'summary' => 'Confirm appointment slot for patient',
            'payload' => ['reference_code' => 'APT-DEMO01'],
            'status' => ApprovalStatus::Pending,
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_notes' => null,
        ];
    }
}
