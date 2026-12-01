<?php

namespace App\Domains\Inbox\Services;

use App\Domains\Inbox\Enums\MessageTemplateCategory;
use App\Models\Business;

class MessageTemplateLibraryService
{
    /**
     * Return all industry starter pack names available in the library.
     *
     * @return array<int, string>
     */
    public function availableIndustries(): array
    {
        return array_keys($this->starterPacks());
    }

    /**
     * Seed the business workspace with industry-matched starter templates on first load.
     */
    public function ensureStarterTemplatesForBusiness(Business $business): void
    {
        if ($business->messageTemplates()->exists()) {
            return;
        }

        $industry = in_array($business->industry, $this->availableIndustries(), true)
            ? (string) $business->industry
            : 'General Business';

        $this->importIndustryPack($business, $industry);

        if ($industry !== 'General Business') {
            $this->importIndustryPack($business, 'General Business');
        }
    }

    /**
     * Import any missing starter templates from a specific industry pack into the workspace.
     */
    public function importIndustryPack(Business $business, string $industry): int
    {
        $packs = $this->starterPacks();
        $templates = $packs[$industry] ?? $packs['General Business'];
        $imported = 0;

        foreach ($templates as $item) {
            $exists = $business->messageTemplates()
                ->where('name', $item['name'])
                ->where('category', $item['category']->value)
                ->exists();

            if ($exists) {
                continue;
            }

            $business->messageTemplates()->create([
                'name' => $item['name'],
                'category' => $item['category'],
                'industry' => $industry,
                'language' => $item['language'],
                'body' => $item['body'],
                'is_active' => true,
                'is_prebuilt' => true,
            ]);

            $imported++;
        }

        return $imported;
    }

    /**
     * Curated prebuilt starter message templates organized by industry.
     *
     * @return array<string, array<int, array{name: string, category: MessageTemplateCategory, language: string, body: string}>>
     */
    public function starterPacks(): array
    {
        return [
            'Healthcare & Clinics' => [
                [
                    'name' => 'Appointment Confirmed',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Your appointment is confirmed! Please arrive 10 minutes early and carry any previous reports or prescriptions.',
                ],
                [
                    'name' => 'Reschedule Time Slot',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Our coordination team can help reschedule your visit. Please share your preferred day and morning or evening slot.',
                ],
                [
                    'name' => 'Clinic Timings & Location',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Our clinic is open Monday to Saturday. Let us know which specialist you would like to see and we will check the next available slot.',
                ],
                [
                    'name' => 'appointment_reminder',
                    'category' => MessageTemplateCategory::WhatsAppTemplate,
                    'language' => 'en_US',
                    'body' => 'Hello {{1}}, this is a reminder for your upcoming clinic appointment. Reply here if you need to reschedule.',
                ],
                [
                    'name' => 'Patient Website Greeting',
                    'category' => MessageTemplateCategory::WidgetGreeting,
                    'language' => 'en_US',
                    'body' => 'Hi! I visited your website and would like to book an appointment or ask about clinic timings.',
                ],
            ],
            'Real Estate' => [
                [
                    'name' => 'Site Visit Confirmed',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Your property site visit is confirmed. Our property advisor will share the Google Maps pin and meet you at the site entrance.',
                ],
                [
                    'name' => 'Brochure & Floor Plan',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Thank you for your interest! Please let us know your preferred configuration (2BHK/3BHK/commercial) and budget range so our advisor can send matching details.',
                ],
                [
                    'name' => 'site_visit_reminder',
                    'category' => MessageTemplateCategory::WhatsAppTemplate,
                    'language' => 'en_US',
                    'body' => 'Hello {{1}}, your scheduled property visit is coming up soon. Reply here if you would like directions or a different time slot.',
                ],
                [
                    'name' => 'Property Enquiry Greeting',
                    'category' => MessageTemplateCategory::WidgetGreeting,
                    'language' => 'en_US',
                    'body' => 'Hi! I saw a property listing on your website and would like availability details or a site visit.',
                ],
            ],
            'E-commerce & D2C' => [
                [
                    'name' => 'Order Tracking Update',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Thanks for checking in! Please share your Order ID and we will look up your latest dispatch and delivery tracking status.',
                ],
                [
                    'name' => 'Return & Exchange Policy',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'We would be happy to assist with a return or size exchange. Please share your Order ID and reason so our team can raise a pickup request.',
                ],
                [
                    'name' => 'order_update',
                    'category' => MessageTemplateCategory::WhatsAppTemplate,
                    'language' => 'en_US',
                    'body' => 'Hi {{1}}, we have an update regarding your recent order. Reply to this message to view details or speak with support.',
                ],
                [
                    'name' => 'Store Support Greeting',
                    'category' => MessageTemplateCategory::WidgetGreeting,
                    'language' => 'en_US',
                    'body' => 'Hi! I am browsing your online store and have a question about a product or my order.',
                ],
            ],
            'Education & Coaching' => [
                [
                    'name' => 'Batch & Fee Details',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Thank you for reaching out! Please share the course or exam you are targeting and we will send upcoming batch dates and fee details.',
                ],
                [
                    'name' => 'Counselling Call Scheduled',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Your counselling session with our academic advisor has been noted. Feel free to share any questions beforehand.',
                ],
                [
                    'name' => 'admission_follow_up',
                    'category' => MessageTemplateCategory::WhatsAppTemplate,
                    'language' => 'en_US',
                    'body' => 'Hello {{1}}, admissions for the upcoming batch are open. Reply here if you would like to speak with a counsellor.',
                ],
                [
                    'name' => 'Admissions Greeting',
                    'category' => MessageTemplateCategory::WidgetGreeting,
                    'language' => 'en_US',
                    'body' => 'Hi! I visited your website and want details on courses, batch timings, and admissions.',
                ],
            ],
            'Hospitality & Travel' => [
                [
                    'name' => 'Reservation Confirmed',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Your reservation is confirmed! Let us know your estimated arrival time or any special check-in preferences.',
                ],
                [
                    'name' => 'Package & Room Availability',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'We would love to host you! Please share your travel dates and number of guests so we can confirm room availability and rates.',
                ],
                [
                    'name' => 'reservation_reminder',
                    'category' => MessageTemplateCategory::WhatsAppTemplate,
                    'language' => 'en_US',
                    'body' => 'Hello {{1}}, we look forward to welcoming you soon. Reply here for directions or check-in assistance.',
                ],
                [
                    'name' => 'Concierge Greeting',
                    'category' => MessageTemplateCategory::WidgetGreeting,
                    'language' => 'en_US',
                    'body' => 'Hi! I would like to check availability, pricing, or packages on WhatsApp.',
                ],
            ],
            'Salons, Gyms & Local Services' => [
                [
                    'name' => 'Service Slot Confirmed',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Your service booking is confirmed! Please let us know at least 2 hours in advance if you need to change your time.',
                ],
                [
                    'name' => 'Packages & Membership',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Here are our current service packages and membership options. Let us know which service or trial session you would like to book.',
                ],
                [
                    'name' => 'booking_reminder',
                    'category' => MessageTemplateCategory::WhatsAppTemplate,
                    'language' => 'en_US',
                    'body' => 'Hi {{1}}, a quick reminder about your upcoming service appointment. Reply if you need to adjust your slot.',
                ],
                [
                    'name' => 'Service Booking Greeting',
                    'category' => MessageTemplateCategory::WidgetGreeting,
                    'language' => 'en_US',
                    'body' => 'Hi! I would like to book a service slot or ask about membership plans.',
                ],
            ],
            'General Business' => [
                [
                    'name' => 'Handover Acknowledgment',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Hi! A team member has joined the chat to assist you directly. How can we help today?',
                ],
                [
                    'name' => 'Closing Follow-Up',
                    'category' => MessageTemplateCategory::QuickReply,
                    'language' => 'en_US',
                    'body' => 'Thank you for contacting us! Please let us know if there is anything else we can assist you with.',
                ],
                [
                    'name' => 'general_follow_up',
                    'category' => MessageTemplateCategory::WhatsAppTemplate,
                    'language' => 'en_US',
                    'body' => 'Hello {{1}}, following up on your recent enquiry. Reply to this message whenever you are ready to continue.',
                ],
            ],
        ];
    }
}
