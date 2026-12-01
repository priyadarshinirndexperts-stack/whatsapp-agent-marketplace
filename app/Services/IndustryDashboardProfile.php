<?php

namespace App\Services;

class IndustryDashboardProfile
{
    /**
     * Return tailored client dashboard terminology and guidance for a business industry.
     *
     * @return array{
     *     headline_subtitle: string,
     *     outcome_metric_label: string,
     *     pending_metric_label: string,
     *     knowledge_card_title: string,
     *     recommended_heading: string,
     *     recommended_subtitle: string,
     *     daily_focus_title: string,
     *     daily_tips: array<int, string>
     * }
     */
    public static function forIndustry(?string $industry): array
    {
        return match ($industry) {
            'Healthcare & Clinics' => [
                'headline_subtitle' => 'Automate patient appointment scheduling, clinic inquiries, and compliant care-team handovers on WhatsApp.',
                'outcome_metric_label' => 'Clinic Appointments',
                'pending_metric_label' => 'awaiting coordinator confirmation',
                'knowledge_card_title' => 'Clinic Info & Doctors',
                'recommended_heading' => 'Ready-to-Use Healthcare & Clinics Agents',
                'recommended_subtitle' => 'Automated WhatsApp AI assistants for healthcare practices—handling patient inquiries, appointment scheduling, and compliant care-team escalations.',
                'daily_focus_title' => 'Today at Your Clinic Desk',
                'daily_tips' => [
                    'Review and confirm pending patient appointment requests.',
                    'Keep doctor timings and consultation fees approved in Clinic Info.',
                ],
            ],
            'Real Estate' => [
                'headline_subtitle' => 'Capture and qualify buyer or tenant enquiries, match listings, and coordinate site visits on WhatsApp.',
                'outcome_metric_label' => 'Site Visits & Leads',
                'pending_metric_label' => 'awaiting property advisor follow-up',
                'knowledge_card_title' => 'Listings & Pricing Hub',
                'recommended_heading' => 'Ready-to-Use Real Estate Agents',
                'recommended_subtitle' => 'Qualify budgets, locations, and property visits automatically before routing to advisors.',
                'daily_focus_title' => 'Sales & Site Visit Queue',
                'daily_tips' => [
                    'Follow up on newly qualified property enquiries and scheduled site visits.',
                    'Keep active project pricing and availability updated in Listings & Pricing.',
                ],
            ],
            'E-commerce & D2C' => [
                'headline_subtitle' => 'Handle order tracking, product questions, COD confirmations, and returns smoothly on WhatsApp.',
                'outcome_metric_label' => 'Order & Return Requests',
                'pending_metric_label' => 'awaiting store review',
                'knowledge_card_title' => 'Catalog & Store Policies',
                'recommended_heading' => 'Ready-to-Use E-commerce Agents',
                'recommended_subtitle' => 'Resolve common delivery and return enquiries without manual support queues.',
                'daily_focus_title' => 'Store Support Queue',
                'daily_tips' => [
                    'Verify pending COD confirmations and return requests.',
                    'Keep return windows and shipping policies updated in Catalog & Policies.',
                ],
            ],
            'Education & Coaching' => [
                'headline_subtitle' => 'Answer course enquiries, capture student admissions, and route counselling requests on WhatsApp.',
                'outcome_metric_label' => 'Admissions & Enquiries',
                'pending_metric_label' => 'awaiting counsellor follow-up',
                'knowledge_card_title' => 'Courses & Fee Structure',
                'recommended_heading' => 'Ready-to-Use Education Agents',
                'recommended_subtitle' => 'Guide prospective students through batches, eligibility, and fee details.',
                'daily_focus_title' => 'Admissions Desk Queue',
                'daily_tips' => [
                    'Review new student enquiries and scheduled counselling calls.',
                    'Keep batch dates and fee brochures approved in Courses & Fees.',
                ],
            ],
            'Hospitality & Travel' => [
                'headline_subtitle' => 'Manage reservation enquiries, guest support, and travel package requests on WhatsApp.',
                'outcome_metric_label' => 'Reservations & Guest Requests',
                'pending_metric_label' => 'awaiting concierge confirmation',
                'knowledge_card_title' => 'Rooms, Packages & Policies',
                'recommended_heading' => 'Ready-to-Use Hospitality Agents',
                'recommended_subtitle' => 'Respond instantly to availability and check-in questions 24/7.',
                'daily_focus_title' => 'Front Office & Concierge Queue',
                'daily_tips' => [
                    'Confirm pending reservation requests and guest check-in notes.',
                    'Keep seasonal rates and check-in policies current.',
                ],
            ],
            'Salons, Gyms & Local Services' => [
                'headline_subtitle' => 'Book service slots, answer membership enquiries, and keep your appointment calendar full on WhatsApp.',
                'outcome_metric_label' => 'Service Bookings',
                'pending_metric_label' => 'awaiting desk confirmation',
                'knowledge_card_title' => 'Services & Membership Plans',
                'recommended_heading' => 'Ready-to-Use Local Service Agents',
                'recommended_subtitle' => 'Coordinate bookings and membership enquiries without missed calls.',
                'daily_focus_title' => 'Service Bookings & Enquiries',
                'daily_tips' => [
                    'Approve upcoming booking slots and follow up on membership questions.',
                    'Keep service packages and staff hours accurate.',
                ],
            ],
            default => [
                'headline_subtitle' => 'Install ready-to-use AI team members for your WhatsApp channel in minutes — no bot building required.',
                'outcome_metric_label' => 'Verified Bookings & Leads',
                'pending_metric_label' => 'awaiting team confirmation',
                'knowledge_card_title' => 'Business Knowledge Hub',
                'recommended_heading' => 'Ready-to-Use Industry Agents',
                'recommended_subtitle' => 'Install a specialized agent and configure your business details in minutes.',
                'daily_focus_title' => 'Daily Operations Queue',
                'daily_tips' => [
                    'Review pending confirmations from your AI assistants.',
                    'Keep your approved business facts updated.',
                ],
            ],
        };
    }
}
