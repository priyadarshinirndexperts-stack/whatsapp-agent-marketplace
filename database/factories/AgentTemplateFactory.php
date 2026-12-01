<?php

namespace Database\Factories;

use App\Domains\Marketplace\Models\AgentTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AgentTemplate>
 */
class AgentTemplateFactory extends Factory
{
    protected $model = AgentTemplate::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->words(3, true).' Agent';

        return [
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 9999),
            'name' => Str::title($name),
            'industry' => 'Healthcare & Clinics',
            'tagline' => 'Ready-to-use WhatsApp specialist for clinic operations.',
            'purpose' => 'Handles routine clinic enquiries and coordinates appointments with clinic staff oversight.',
            'supported_tasks' => [
                'Answer approved clinic FAQs',
                'Collect appointment preferences',
                'Escalate urgent queries to staff',
            ],
            'required_knowledge' => ['service', 'policy'],
            'integrations_spec' => [
                ['name' => 'Clinic Calendar', 'requirement' => 'optional', 'description' => 'Syncs available time slots.'],
                ['name' => 'Payments', 'requirement' => 'unavailable', 'description' => 'Not required for appointment requests.'],
            ],
            'limitations' => [
                'Does not provide medical diagnosis or treatment advice.',
                'Urgent symptoms are immediately escalated to clinic staff.',
            ],
            'example_conversations' => [
                [
                    'title' => 'Book a Consultation',
                    'turns' => [
                        ['role' => 'patient', 'text' => 'Hi, can I book a dental checkup tomorrow morning?'],
                        ['role' => 'agent', 'text' => 'I can help with that. May I have your full name and preferred time between 9:00 AM and 12:00 PM?'],
                    ],
                ],
            ],
            'default_config' => [
                'tone' => 'warm_empathetic',
                'languages' => ['English'],
                'business_hours' => 'Mon-Sat 09:00-18:00',
                'qualification_questions' => [
                    'Patient full name',
                    'Preferred service or doctor',
                    'Preferred date and time window',
                ],
                'escalation_rules' => [
                    'escalate_medical_advice' => true,
                    'escalate_on_human_request' => true,
                    'escalation_contact' => 'Front Desk Team',
                ],
                'permitted_actions' => [
                    'answer_approved_faqs' => true,
                    'collect_booking_request' => true,
                    'require_staff_approval_for_confirmations' => true,
                ],
            ],
            'is_featured' => true,
            'is_active' => true,
        ];
    }
}
