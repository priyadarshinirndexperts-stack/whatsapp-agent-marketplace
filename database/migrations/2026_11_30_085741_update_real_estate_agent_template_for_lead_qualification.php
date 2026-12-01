<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Point the real estate agent at property listings, lead qualification, site visits, and advisor handover.
     *
     * Agents already installed keep their own settings; the new options default on in code when missing.
     */
    public function up(): void
    {
        DB::table('agent_templates')
            ->where('slug', 'property-lead-agent')
            ->update([
                'tagline' => 'Qualifies buyer and tenant WhatsApp enquiries, matches listings, and books site visits.',
                'purpose' => 'Qualifies inbound real estate leads (buy or rent, property type, area, budget, bedrooms, timeline), shares matching approved listings, books site visits for advisor approval, and hands hot leads to a property advisor with a summary.',
                'supported_tasks' => json_encode([
                    'Qualify buyer/renter budget, area, property type, and timeline',
                    'Share matching approved property listings',
                    'Book site visits for advisor approval',
                    'Hand hot leads to a property advisor with a summary',
                ]),
                'required_knowledge' => json_encode(['listing', 'faq']),
                'default_config' => json_encode([
                    'tone' => 'professional_clear',
                    'languages' => ['English'],
                    'business_hours' => 'Mon-Sun 09:30-19:00',
                    'qualification_questions' => [
                        'Buy or rent',
                        'Property type (apartment, villa, plot, or commercial)',
                        'Preferred area or locality',
                        'Budget range',
                        'Bedrooms (BHK)',
                        'When they plan to buy or move',
                    ],
                    'escalation_rules' => [
                        'escalate_medical_advice' => false,
                        'escalate_on_human_request' => true,
                        'escalation_contact' => 'Property Advisor Team',
                    ],
                    'permitted_actions' => [
                        'answer_approved_faqs' => true,
                        'collect_booking_request' => true,
                        'require_staff_approval_for_confirmations' => true,
                        'qualify_leads' => true,
                        'handover_hot_leads' => true,
                    ],
                ]),
                'updated_at' => now(),
            ]);
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('agent_templates')
            ->where('slug', 'property-lead-agent')
            ->update([
                'required_knowledge' => json_encode(['service', 'faq']),
                'updated_at' => now(),
            ]);
    }
};
