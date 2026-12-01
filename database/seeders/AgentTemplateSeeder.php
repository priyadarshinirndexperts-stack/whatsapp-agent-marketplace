<?php

namespace Database\Seeders;

use App\Domains\Marketplace\Models\AgentTemplate;
use Illuminate\Database\Seeder;

class AgentTemplateSeeder extends Seeder
{
    /**
     * Default settings for the real estate agent: qualification questions, advisor escalation, and hot-lead handover.
     */
    public const REAL_ESTATE_DEFAULT_CONFIG = [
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
    ];

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $templates = [
            [
                'slug' => 'clinic-appointment-agent',
                'name' => 'Patient Care & Scheduling Agent',
                'industry' => 'Healthcare & Clinics',
                'tagline' => '24/7 clinical WhatsApp assistant for approved FAQs, patient enquiry intake, Team Inbox handover, and optional MCP booking tools.',
                'purpose' => 'Coordinates patient WhatsApp conversations 24/7 from your approved Knowledge Hub: answers clinic hours, doctor, consultation fee, and policy FAQs; captures patient enquiry details for Team Inbox; connects to your booking or EHR system via Website Tools (MCP) when configured; and escalates clinical or urgent chats to medical staff. Without MCP tools connected, it runs cleanly as a simple FAQ, enquiry, and handover bot.',
                'supported_tasks' => [
                    'Answer approved clinic hours, doctor profiles, consultation fees, and insurance/policy FAQs from Knowledge Hub',
                    'Capture structured patient enquiry details (name, service/department, callback preference) and route to Team Inbox',
                    'Run approved Website Tools (MCP) when connected in Step 4 (e.g., live slot checks or external bookings) with customer confirmation',
                    'Escalate symptoms, medical advice, lab reports, billing issues, or human requests immediately to clinical staff',
                ],
                'required_knowledge' => ['service', 'policy', 'faq'],
                'integrations_spec' => [
                    ['name' => 'WhatsApp Cloud Channel', 'requirement' => 'required', 'description' => 'Connect your clinic WhatsApp number in Step 1 of setup to receive patient messages and send replies.'],
                    ['name' => 'Knowledge Hub & Website Import', 'requirement' => 'optional', 'description' => 'Imports approved clinic website pages, PDFs, or manual entries so replies strictly match verified clinic info.'],
                    ['name' => 'Website Tools (MCP)', 'requirement' => 'optional', 'description' => 'Connect your website or clinic booking MCP server in Step 4. Without MCP, the agent acts as a simple FAQ and Team Inbox handover bot.'],
                    ['name' => 'Website Chat Widget & Meta Templates', 'requirement' => 'optional', 'description' => 'Add a click-to-WhatsApp widget on your website and send Meta-verified templates past the 24h reply window.'],
                    ['name' => 'Payment Collection', 'requirement' => 'unavailable', 'description' => 'Consultation payments remain at the clinic desk; the agent never collects payments over WhatsApp.'],
                ],
                'limitations' => [
                    'Answers only from approved Knowledge Hub entries—never invents doctors, prices, or clinic hours.',
                    'Does not diagnose symptoms, interpret lab reports, or give medical advice.',
                    'External booking or write actions only run when you connect and enable Website Tools (MCP) in Step 4.',
                    'Immediately escalates emergencies, clinical questions, and human-agent requests to your Team Inbox.',
                ],
                'example_conversations' => [
                    [
                        'title' => 'Clinic Hours, Insurance & Patient Intake',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'Are you open on Saturdays, do you accept Star Health insurance, and can I book with Dr. Mehta?'],
                            ['role' => 'agent', 'text' => 'Yes, we are open Monday to Saturday from 9:00 AM to 6:00 PM and accept Star Health for eligible outpatient procedures. I can pass your Saturday request for Dr. Mehta to our coordination team—may I have your full name and preferred time?'],
                            ['role' => 'patient', 'text' => 'Riya Sharma, around 10:30 AM.'],
                            ['role' => 'agent', 'text' => 'Thank you, Riya. I have saved your details for Saturday around 10:30 AM with Dr. Mehta so our coordination team can assist you shortly in Team Inbox.'],
                        ],
                    ],
                    [
                        'title' => 'After-Hours Patient Enquiry Intake',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'Hello, I need information about physiotherapy sessions after knee surgery.'],
                            ['role' => 'agent', 'text' => 'I can capture your enquiry for our physiotherapy team. Could you share your name and preferred callback time tomorrow?'],
                        ],
                    ],
                ],
                'default_config' => [
                    'tone' => 'warm_empathetic',
                    'languages' => ['English'],
                    'business_hours' => 'Mon-Sat 09:00-18:00',
                    'qualification_questions' => [
                        'Patient full name',
                        'Preferred service, doctor, or department enquiry',
                        'Preferred date, time window, or callback time',
                        'New or returning patient',
                    ],
                    'escalation_rules' => [
                        'escalate_medical_advice' => true,
                        'escalate_on_human_request' => true,
                        'escalation_contact' => 'Clinic Coordination Team',
                    ],
                    'permitted_actions' => [
                        'answer_approved_faqs' => true,
                        'capture_patient_enquiries' => true,
                        'collect_booking_request' => true,
                        'require_staff_approval_for_confirmations' => true,
                    ],
                ],
                'is_featured' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'property-lead-agent',
                'name' => 'Property Lead Agent',
                'industry' => 'Real Estate',
                'tagline' => 'Qualifies buyer and tenant WhatsApp enquiries, matches approved listings, runs optional MCP tools, and hands hot leads to advisors.',
                'purpose' => 'Qualifies inbound WhatsApp leads (buy or rent, property type, area, budget, bedrooms, move-in timeline), shares matching approved listings from your Knowledge Hub, runs optional Website Tools (MCP) or CRM sync when configured, and hands hot leads to your Team Inbox. Without MCP tools connected, it acts cleanly as a simple listing FAQ, lead qualification, and advisor handover bot.',
                'supported_tasks' => [
                    'Qualify buyer/renter intent, area, property type, budget, BHK, and move-in timeline',
                    'Share matching approved property listings, pricing, and FAQs from Knowledge Hub',
                    'Trigger approved Website Tools (MCP) when connected in Step 4 (e.g., live inventory or site-visit tools) with customer confirmation',
                    'Hand hot leads and direct advisor requests to your Team Inbox with full conversation summary',
                ],
                'required_knowledge' => ['listing', 'faq'],
                'integrations_spec' => [
                    ['name' => 'WhatsApp Cloud Channel', 'requirement' => 'required', 'description' => 'Connect your business WhatsApp number in Step 1 of setup to receive property enquiries and send replies.'],
                    ['name' => 'Knowledge Hub & Listings Import', 'requirement' => 'optional', 'description' => 'Imports approved property listings, brochures, and website pages so pricing and specs stay accurate.'],
                    ['name' => 'Website Tools (MCP)', 'requirement' => 'optional', 'description' => 'Connect your CRM or property booking MCP server in Step 4. Without MCP, the agent acts as a simple listing FAQ and lead handover bot.'],
                    ['name' => 'Website Chat Widget & Meta Templates', 'requirement' => 'optional', 'description' => 'Add a WhatsApp button to your property site and follow up past 24h using Meta-verified templates.'],
                    ['name' => 'Payment Collection', 'requirement' => 'unavailable', 'description' => 'Booking deposits and token payments remain offline; the agent never collects payments over WhatsApp.'],
                ],
                'limitations' => [
                    'Only shares listings, amenities, and pricing published in your approved Knowledge Hub.',
                    'Does not negotiate prices or confirm site visits offline unless handled via a connected Website Tool (MCP) or advisor.',
                    'External booking or write actions only run when you connect and enable Website Tools (MCP) in Step 4.',
                ],
                'example_conversations' => [
                    [
                        'title' => 'Apartment Enquiry',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'Looking for a 2BHK apartment near Indiranagar.'],
                            ['role' => 'agent', 'text' => 'I can help match available listings. Are you looking to buy or rent, and what is your approximate budget range?'],
                        ],
                    ],
                    [
                        'title' => 'Advisor Handover',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'I want to visit the Green Meadows 3BHK this Saturday at 11.'],
                            ['role' => 'agent', 'text' => 'Great choice! May I have your name so I can pass your Saturday 11:00 visit request for Green Meadows 3BHK directly to our property advisor?'],
                        ],
                    ],
                ],
                'default_config' => self::REAL_ESTATE_DEFAULT_CONFIG,
                'is_featured' => true,
                'is_active' => true,
            ],
        ];

        foreach ($templates as $template) {
            AgentTemplate::query()->updateOrCreate(
                ['slug' => $template['slug']],
                $template
            );
        }

        // Remove non-focus and legacy standalone templates unless an existing workspace installed them.
        $deprecatedQuery = AgentTemplate::query()
            ->whereNotIn('slug', ['clinic-appointment-agent', 'property-lead-agent']);

        (clone $deprecatedQuery)->whereDoesntHave('installedAgents')->delete();
        $deprecatedQuery->update(['is_active' => false]);
    }
}
