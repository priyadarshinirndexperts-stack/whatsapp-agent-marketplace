<?php

namespace Database\Seeders;

use App\Domains\KnowledgeHub\Enums\KnowledgeSourceType;
use App\Domains\KnowledgeHub\Models\KnowledgeSource;
use App\Domains\KnowledgeHub\Models\KnowledgeVersion;
use App\Models\Business;
use App\Models\User;
use Illuminate\Database\Seeder;

class KnowledgeSourceSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $this->seedBusiness('demo-clinic', 'test@example.com', [
            [
                'type' => KnowledgeSourceType::Policy,
                'title' => 'Clinic Hours & Appointment Policy',
                'content' => 'Open Monday to Saturday from 9:00 AM to 6:00 PM (closed Sundays). Patients are requested to arrive 10 minutes before their confirmed slot. Rescheduling is free up to 4 hours prior.',
            ],
            [
                'type' => KnowledgeSourceType::Service,
                'title' => 'Consultations & Doctors',
                'content' => 'General Physician Consultation (Dr. Mehta) — $40. Dental Checkup & Cleaning (Dr. Nair) — $55. Pediatric Consultation (Dr. Patel) — $45.',
            ],
            [
                'type' => KnowledgeSourceType::Faq,
                'title' => 'Insurance, Parking & Walk-In FAQs',
                'content' => 'Free patient parking is available behind Building B. Cashless outpatient coverage is supported for Star Health and HDFC ERGO with a valid policy card. Walk-ins are accepted based on same-day slot availability.',
            ],
        ]);

        $this->seedBusiness('horizon-realty', 'realestate@example.com', [
            [
                'type' => KnowledgeSourceType::Listing,
                'title' => 'Green Meadows Residences — 3 BHK, Indiranagar (Sale)',
                'content' => 'For sale: 3 BHK apartment in Indiranagar, Bengaluru. 1,650 sq ft, 7th floor, east facing. Price ₹1.45 Cr (negotiable within 3%). Ready to move. 2 covered parking spaces, clubhouse, gym, and pool. 5 minutes from Indiranagar Metro.',
            ],
            [
                'type' => KnowledgeSourceType::Listing,
                'title' => 'Lakeview Heights — 2 BHK, Whitefield (Sale)',
                'content' => 'For sale: 2 BHK apartment in Whitefield, Bengaluru. 1,180 sq ft. Price ₹82 lakh. Under construction, possession December 2027. RERA registered. 10 minutes from ITPL; lake-facing units available.',
            ],
            [
                'type' => KnowledgeSourceType::Listing,
                'title' => 'Palm Grove Villas — 4 BHK Villa, Sarjapur Road (Sale)',
                'content' => 'For sale: 4 BHK independent villa on Sarjapur Road, Bengaluru. 3,200 sq ft built-up on a 2,400 sq ft plot with a private garden. Price ₹3.1 Cr. Ready to move. Gated community with 24x7 security.',
            ],
            [
                'type' => KnowledgeSourceType::Listing,
                'title' => 'Koramangala Studio Lofts — 1 BHK, Koramangala (Rent)',
                'content' => 'For rent: 1 BHK apartment in Koramangala 5th Block, Bengaluru. 650 sq ft, semi-furnished. Rent ₹28,000 per month plus ₹1.5 lakh refundable deposit. Available immediately. Bachelors and families welcome.',
            ],
            [
                'type' => KnowledgeSourceType::Listing,
                'title' => 'HSR Family Flat — 2 BHK, HSR Layout (Rent)',
                'content' => 'For rent: 2 BHK apartment in HSR Layout Sector 2, Bengaluru. 1,100 sq ft, unfurnished with modular kitchen. Rent ₹38,000 per month plus ₹2.5 lakh refundable deposit. Available from next month. Near Agara Lake.',
            ],
            [
                'type' => KnowledgeSourceType::Listing,
                'title' => 'Hebbal Business Park — Office Space, Hebbal (Lease)',
                'content' => 'For lease: commercial office space in Hebbal, Bengaluru. 2,400 sq ft, warm shell, seats about 30. Lease ₹1.2 lakh per month, 3-year lock-in. Available now. Close to the airport road.',
            ],
            [
                'type' => KnowledgeSourceType::Faq,
                'title' => 'Site Visits & Booking a Property',
                'content' => 'Site visits run every day from 10:00 AM to 6:00 PM and take about 45 minutes; a Horizon advisor accompanies every visit. To reserve a property after the visit, a token amount of ₹1 lakh is payable, fully refundable within 7 days.',
            ],
            [
                'type' => KnowledgeSourceType::Faq,
                'title' => 'Home Loans & Documents',
                'content' => 'We work with SBI, HDFC, and ICICI home loan teams who can pre-approve buyers in 3-5 working days. Buyers need PAN, Aadhaar, 6 months of bank statements, and 3 months of salary slips (or 2 years of ITR if self-employed).',
            ],
        ], linkToAgentSlug: 'property-lead-agent');
    }

    /**
     * Create approved knowledge for a demo workspace, optionally linking it to that workspace's installed agent.
     *
     * @param  array<int, array{type: KnowledgeSourceType, title: string, content: string}>  $items
     */
    private function seedBusiness(string $businessSlug, string $approverEmail, array $items, ?string $linkToAgentSlug = null): void
    {
        $business = Business::query()->firstWhere('slug', $businessSlug);

        if (! $business instanceof Business) {
            return;
        }

        $approverId = User::query()->where('email', $approverEmail)->value('id');
        $sourceIds = [];

        foreach ($items as $item) {
            $source = KnowledgeSource::query()->firstOrCreate(
                [
                    'business_id' => $business->getKey(),
                    'title' => $item['title'],
                ],
                [
                    'type' => $item['type'],
                    'is_shared' => true,
                    'last_verified_at' => now(),
                ]
            );

            KnowledgeVersion::query()->firstOrCreate(
                [
                    'knowledge_source_id' => $source->getKey(),
                    'version' => 1,
                ],
                [
                    'content' => $item['content'],
                    'metadata' => ['seeded' => true],
                    'is_approved' => true,
                    'approved_by' => $approverId,
                    'approved_at' => now(),
                ]
            );

            $sourceIds[] = $source->getKey();
        }

        if ($linkToAgentSlug === null) {
            return;
        }

        $business->installedAgents()
            ->whereHas('template', fn ($query) => $query->where('slug', $linkToAgentSlug))
            ->get()
            ->each(fn ($agent) => $agent->knowledgeSources()->syncWithoutDetaching($sourceIds));
    }
}
