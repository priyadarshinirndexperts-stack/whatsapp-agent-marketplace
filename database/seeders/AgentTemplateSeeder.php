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
                'tagline' => 'All-in-one clinical WhatsApp assistant for patient FAQs, enquiry intake, appointment scheduling, and care-team escalation.',
                'purpose' => 'Acts as a unified 24/7 WhatsApp care coordinator for clinics: answers approved clinic hours, specialist, pricing, and insurance questions; captures structured patient enquiry details; checks open slots and coordinates appointment requests; and escalates clinical or urgent cases to medical staff.',
                'supported_tasks' => [
                    'Answer clinic hours, address, doctor profiles, consultation fees, and insurance FAQs from approved Knowledge Hub content',
                    'Greet inbound patient enquiries 24/7, collect name, department/service, and callback preference',
                    'Check live slot availability and coordinate appointment booking or rescheduling requests',
                    'Escalate clinical questions, lab reports, billing issues, or emergencies immediately to clinical staff',
                ],
                'required_knowledge' => ['service', 'policy'],
                'integrations_spec' => [
                    ['name' => 'Built-in Clinic Scheduler (or External Calendar)', 'requirement' => 'optional', 'description' => 'Checks live doctor availability and logs appointment requests for staff confirmation.'],
                    ['name' => 'Website Knowledge Sync', 'requirement' => 'optional', 'description' => 'Imports approved clinic service, doctor, and insurance pages into the Knowledge Hub.'],
                    ['name' => 'Clinic CRM / Patient Record Webhook', 'requirement' => 'optional', 'description' => 'Logs new patient enquiry tickets and booking requests for follow-up.'],
                    ['name' => 'Payment Collection', 'requirement' => 'unavailable', 'description' => 'Consultation payments remain at the clinic desk unless explicitly enabled later.'],
                ],
                'limitations' => [
                    'Answers only from approved Knowledge Hub content—never invents pricing, doctors, or medical claims.',
                    'Does not diagnose symptoms, interpret lab reports, or give medical advice.',
                    'Cannot confirm a booking without staff approval or connected calendar confirmation.',
                    'Immediately escalates emergencies and urgent medical symptoms to clinic staff.',
                ],
                'example_conversations' => [
                    [
                        'title' => 'Clinic Hours, Insurance & Appointment in One Flow',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'Are you open on Saturdays, do you accept Star Health insurance, and can I book with Dr. Mehta?'],
                            ['role' => 'agent', 'text' => 'Yes, we are open Monday to Saturday from 9:00 AM to 6:00 PM and accept Star Health for eligible outpatient procedures. I can help coordinate a Saturday appointment with Dr. Mehta—may I have your full name and preferred time?'],
                            ['role' => 'patient', 'text' => 'Riya Sharma, around 10:30 AM.'],
                            ['role' => 'agent', 'text' => 'Thank you, Riya. I have logged your request for Saturday at 10:30 AM with Dr. Mehta. Our coordination team will confirm your exact slot shortly.'],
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
                'tagline' => 'Qualifies buyer and tenant WhatsApp enquiries, matches listings, and books site visits.',
                'purpose' => 'Qualifies inbound real estate leads (buy or rent, property type, area, budget, bedrooms, timeline), shares matching approved listings, books site visits for advisor approval, and hands hot leads to a property advisor with a summary.',
                'supported_tasks' => [
                    'Qualify buyer/renter budget, area, property type, and timeline',
                    'Share matching approved property listings',
                    'Book site visits for advisor approval',
                    'Hand hot leads to a property advisor with a summary',
                ],
                'required_knowledge' => ['listing', 'faq'],
                'integrations_spec' => [
                    ['name' => 'Built-in Site Visit Scheduler', 'requirement' => 'optional', 'description' => 'Books site visits without double-booking and queues them for advisor approval.'],
                    ['name' => 'Real Estate CRM', 'requirement' => 'optional', 'description' => 'Syncs qualified lead profiles to your CRM pipeline through signed webhooks.'],
                ],
                'limitations' => [
                    'Only shares listings and pricing published in your Knowledge Hub.',
                    'Does not negotiate prices or confirm availability without an advisor.',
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
                        'title' => 'Site Visit',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'Can I see the Green Meadows 3BHK this Saturday at 11?'],
                            ['role' => 'agent', 'text' => 'Saturday 11:00 is open. May I have your name to book the site visit? Our advisor will confirm it shortly.'],
                        ],
                    ],
                ],
                'default_config' => self::REAL_ESTATE_DEFAULT_CONFIG,
                'is_featured' => true,
                'is_active' => true,
            ],
            [
                'slug' => 'ecommerce-order-support-agent',
                'name' => 'Store Support & Order Agent',
                'industry' => 'E-commerce & D2C',
                'tagline' => 'Answers product, shipping, and return questions, captures COD confirmations, and routes order escalations.',
                'purpose' => 'Serves as a 24/7 WhatsApp store assistant for D2C and retail brands: answers product, shipping, warranty, and return FAQs from Knowledge Hub; schedules return/callback slots; and escalates damaged-order or refund requests to store support.',
                'supported_tasks' => [
                    'Answer shipping timelines, return policies, sizing, and catalog pricing from approved Knowledge Hub',
                    'Collect customer name, order reference, and preferred callback slot',
                    'Escalate refund, damaged item, or urgent delivery complaints to human staff',
                ],
                'required_knowledge' => ['service', 'policy'],
                'integrations_spec' => [
                    ['name' => 'Built-in Callback Scheduler', 'requirement' => 'optional', 'description' => 'Schedules support callbacks or pickup windows for staff review.'],
                    ['name' => 'Website Storefront Knowledge Sync', 'requirement' => 'optional', 'description' => 'Imports product and policy pages from your storefront URL.'],
                ],
                'limitations' => [
                    'Only quotes prices, discounts, and return windows stored in approved Knowledge Hub entries.',
                    'Cannot process card refunds or alter carrier tracking without staff confirmation.',
                ],
                'example_conversations' => [
                    [
                        'title' => 'Return Policy & Pickup Callback',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'What is your return window if a t-shirt size does not fit?'],
                            ['role' => 'agent', 'text' => 'We offer easy 7-day size exchanges and returns on unworn items with tags attached. Would you like me to schedule a pickup or support callback?'],
                        ],
                    ],
                ],
                'default_config' => [
                    'tone' => 'friendly_concise',
                    'languages' => ['English'],
                    'business_hours' => 'Mon-Sat 09:00-20:00',
                    'qualification_questions' => ['Customer name', 'Product or Order ID', 'Preferred callback time'],
                    'escalation_rules' => [
                        'escalate_medical_advice' => false,
                        'escalate_on_human_request' => true,
                        'escalation_contact' => 'Store Support Team',
                    ],
                    'permitted_actions' => [
                        'answer_approved_faqs' => true,
                        'capture_patient_enquiries' => true,
                        'collect_booking_request' => true,
                        'require_staff_approval_for_confirmations' => true,
                    ],
                ],
                'is_featured' => true,
                'is_active' => false,
            ],
            [
                'slug' => 'education-admissions-agent',
                'name' => 'Admissions & Course Counsellor',
                'industry' => 'Education & Coaching',
                'tagline' => 'Answers batch dates, syllabus, and fee questions and books student counselling calls.',
                'purpose' => 'Helps academies, coaching institutes, and training centres answer course enquiries 24/7 from approved brochures, qualify student goals, and schedule counselling sessions.',
                'supported_tasks' => [
                    'Share approved course curriculum, batch timings, eligibility, and fee details',
                    'Qualify student interest, target exam/course, and preferred study mode',
                    'Book counselling slots for academic advisors to confirm',
                ],
                'required_knowledge' => ['service', 'faq'],
                'integrations_spec' => [
                    ['name' => 'Built-in Counselling Scheduler', 'requirement' => 'optional', 'description' => 'Books 1-on-1 counselling calls pending advisor approval.'],
                ],
                'limitations' => [
                    'Shares only published fees, scholarships, and batch dates from approved Knowledge Hub.',
                ],
                'example_conversations' => [
                    [
                        'title' => 'Batch Timing & Counselling Call',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'When does the next weekend batch start and can I speak to a counsellor?'],
                            ['role' => 'agent', 'text' => 'Our next weekend cohort starts on Monday morning/weekend schedule per our brochure. I can book a counselling slot—may I have your full name and preferred time?'],
                        ],
                    ],
                ],
                'default_config' => [
                    'tone' => 'warm_empathetic',
                    'languages' => ['English'],
                    'business_hours' => 'Mon-Sat 09:00-19:00',
                    'qualification_questions' => ['Student name', 'Course or program', 'Preferred counselling time'],
                    'escalation_rules' => [
                        'escalate_medical_advice' => false,
                        'escalate_on_human_request' => true,
                        'escalation_contact' => 'Admissions Desk',
                    ],
                    'permitted_actions' => [
                        'answer_approved_faqs' => true,
                        'capture_patient_enquiries' => true,
                        'collect_booking_request' => true,
                        'require_staff_approval_for_confirmations' => true,
                    ],
                ],
                'is_featured' => false,
                'is_active' => false,
            ],
            [
                'slug' => 'hospitality-concierge-agent',
                'name' => 'Concierge & Reservation Agent',
                'industry' => 'Hospitality & Travel',
                'tagline' => 'Handles room/package FAQs, check-in policies, and reservation requests on WhatsApp.',
                'purpose' => 'Assists hotels, resorts, and travel desks by answering check-in/out timings, amenities, and package FAQs while capturing booking and tour requests.',
                'supported_tasks' => [
                    'Answer room amenities, check-in timings, cancellation rules, and package pricing from Knowledge Hub',
                    'Capture guest reservation enquiries and preferred dates/times',
                    'Escalate custom group bookings or urgent guest requests to concierge staff',
                ],
                'required_knowledge' => ['service', 'policy'],
                'integrations_spec' => [
                    ['name' => 'Built-in Reservation Queue', 'requirement' => 'optional', 'description' => 'Tracks reservation and concierge requests for front-office confirmation.'],
                ],
                'limitations' => [
                    'Cannot confirm final room inventory or collect card payments directly on chat.',
                ],
                'example_conversations' => [
                    [
                        'title' => 'Check-In Time & Reservation Request',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'What is check-in time and is airport pickup available?'],
                            ['role' => 'agent', 'text' => 'Standard check-in starts at 2:00 PM and airport transfers can be arranged per our published rates. Share your name and arrival slot if you would like us to log a request.'],
                        ],
                    ],
                ],
                'default_config' => [
                    'tone' => 'warm_empathetic',
                    'languages' => ['English'],
                    'business_hours' => 'Mon-Sun 08:00-22:00',
                    'qualification_questions' => ['Guest name', 'Room/Package enquiry', 'Preferred date & time'],
                    'escalation_rules' => [
                        'escalate_medical_advice' => false,
                        'escalate_on_human_request' => true,
                        'escalation_contact' => 'Concierge Desk',
                    ],
                    'permitted_actions' => [
                        'answer_approved_faqs' => true,
                        'capture_patient_enquiries' => true,
                        'collect_booking_request' => true,
                        'require_staff_approval_for_confirmations' => true,
                    ],
                ],
                'is_featured' => false,
                'is_active' => false,
            ],
            [
                'slug' => 'local-service-booking-agent',
                'name' => 'Service Booking & Inquiry Agent',
                'industry' => 'Salons, Gyms & Local Services',
                'tagline' => 'Schedules service appointments, answers package and membership questions, and routes priority requests to your team.',
                'purpose' => 'Automates WhatsApp customer support and appointment scheduling for salons, spas, fitness studios, and local service businesses: shares approved pricing and plans, checks open slots, and books appointments.',
                'supported_tasks' => [
                    'Share approved service menus, membership plans, and studio hours',
                    'Check live slot availability and create appointment bookings',
                    'Hand off custom consultations or VIP requests to your team',
                ],
                'required_knowledge' => ['service', 'faq'],
                'integrations_spec' => [
                    ['name' => 'Built-in Service Scheduler', 'requirement' => 'optional', 'description' => 'Prevents double-bookings and queues pending slots for team approval.'],
                ],
                'limitations' => [
                    'Quotes only published service rates and packages approved in Knowledge Hub.',
                ],
                'example_conversations' => [
                    [
                        'title' => 'Salon Service Booking',
                        'turns' => [
                            ['role' => 'patient', 'text' => 'Can I book a haircut tomorrow at 11:30 AM?'],
                            ['role' => 'agent', 'text' => 'Sure! May I have your name to log your haircut request for tomorrow at 11:30 AM?'],
                        ],
                    ],
                ],
                'default_config' => [
                    'tone' => 'friendly_concise',
                    'languages' => ['English'],
                    'business_hours' => 'Tue-Sun 09:00-20:00',
                    'qualification_questions' => ['Customer name', 'Service or package', 'Preferred date & time'],
                    'escalation_rules' => [
                        'escalate_medical_advice' => false,
                        'escalate_on_human_request' => true,
                        'escalation_contact' => 'Service Operations Team',
                    ],
                    'permitted_actions' => [
                        'answer_approved_faqs' => true,
                        'capture_patient_enquiries' => true,
                        'collect_booking_request' => true,
                        'require_staff_approval_for_confirmations' => true,
                    ],
                ],
                'is_featured' => true,
                'is_active' => false,
            ],
        ];

        foreach ($templates as $template) {
            AgentTemplate::query()->updateOrCreate(
                ['slug' => $template['slug']],
                $template
            );
        }

        // Legacy standalone clinic templates were consolidated into Clinic Front-Desk Agent.
        $legacyQuery = AgentTemplate::query()
            ->whereIn('slug', ['clinic-information-agent', 'patient-enquiry-agent']);

        (clone $legacyQuery)->whereDoesntHave('installedAgents')->delete();
        $legacyQuery->update(['is_active' => false]);
    }
}
