<?php

namespace Database\Factories;

use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Models\Business;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<InstalledAgent>
 */
class InstalledAgentFactory extends Factory
{
    protected $model = InstalledAgent::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_id' => Business::factory(),
            'agent_template_id' => AgentTemplate::factory(),
            'whatsapp_account_id' => null,
            'name' => 'Clinic Front-Desk Agent',
            'status' => InstalledAgentStatus::Draft,
            'config' => [
                'tone' => 'warm_empathetic',
                'languages' => ['English'],
                'business_hours' => 'Mon-Sat 09:00-18:00',
                'qualification_questions' => ['Full name', 'Preferred date and time'],
                'escalation_rules' => [
                    'escalate_medical_advice' => true,
                    'escalate_on_human_request' => true,
                    'escalation_contact' => 'Front Desk',
                ],
                'permitted_actions' => [
                    'answer_approved_faqs' => true,
                    'capture_patient_enquiries' => true,
                    'collect_booking_request' => true,
                    'require_staff_approval_for_confirmations' => true,
                ],
            ],
            'onboarding_completed_at' => null,
            'activated_at' => null,
        ];
    }
}
