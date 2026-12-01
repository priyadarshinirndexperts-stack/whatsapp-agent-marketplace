<?php

namespace App\Livewire\Appointments;

use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Enums\IntegrationStatus;
use App\Domains\Integrations\Services\ExternalCalendarService;
use App\Domains\Integrations\Services\WebsiteIntegrationService;
use App\Models\Business;
use App\Services\IndustryDashboardProfile;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Appointments & Bookings')]
class AppointmentsManager extends Component
{
    public string $statusFilter = 'all';

    public string $search = '';

    public ?string $statusMessage = null;

    /**
     * Confirm a pending booking or appointment request.
     */
    public function confirmAppointment(int $appointmentId, WebsiteIntegrationService $service): void
    {
        $this->statusMessage = null;
        $business = $this->requireInboxOperator();
        $appointment = $service->updateAppointmentStatus($business, $appointmentId, AppointmentStatus::Confirmed);

        $this->statusMessage = "Appointment {$appointment->reference_code} confirmed.";
    }

    /**
     * Cancel a booking or appointment and free its time slot.
     */
    public function cancelAppointment(int $appointmentId, WebsiteIntegrationService $service): void
    {
        $this->statusMessage = null;
        $business = $this->requireInboxOperator();
        $appointment = $service->updateAppointmentStatus($business, $appointmentId, AppointmentStatus::Cancelled);

        $this->statusMessage = "Appointment {$appointment->reference_code} cancelled.";
    }

    public function render(): View
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();
        $profile = IndustryDashboardProfile::forIndustry($business?->industry);
        $canOperateInbox = $business instanceof Business && ($user?->canOperateInboxFor($business) ?? false);

        $counts = [
            'all' => 0,
            'whatsapp' => 0,
            AppointmentStatus::PendingApproval->value => 0,
            AppointmentStatus::Confirmed->value => 0,
            AppointmentStatus::Cancelled->value => 0,
        ];

        $appointments = collect();
        $hasExternalCalendar = false;

        if ($business instanceof Business) {
            $hasExternalCalendar = $business->businessIntegrations()
                ->whereIn('provider', [
                    ExternalCalendarService::PROVIDER_GOOGLE_CALENDAR,
                    ExternalCalendarService::PROVIDER_ICAL_FEED,
                ])
                ->where('status', IntegrationStatus::Connected->value)
                ->exists();

            $counts['all'] = $business->appointments()->count();
            $counts['whatsapp'] = $business->appointments()->bookedViaWhatsApp()->count();
            $counts[AppointmentStatus::PendingApproval->value] = $business->appointments()
                ->where('status', AppointmentStatus::PendingApproval->value)
                ->count();
            $counts[AppointmentStatus::Confirmed->value] = $business->appointments()
                ->where('status', AppointmentStatus::Confirmed->value)
                ->count();
            $counts[AppointmentStatus::Cancelled->value] = $business->appointments()
                ->where('status', AppointmentStatus::Cancelled->value)
                ->count();

            $query = $business->appointments()
                ->with('installedAgent')
                ->latest('id');

            if ($this->statusFilter === 'whatsapp') {
                $query->bookedViaWhatsApp();
            } elseif ($this->statusFilter !== 'all') {
                $query->where('status', $this->statusFilter);
            }

            $term = trim($this->search);

            if ($term !== '') {
                $query->where(function ($subQuery) use ($term): void {
                    $subQuery->where('reference_code', 'like', "%{$term}%")
                        ->orWhere('patient_name', 'like', "%{$term}%")
                        ->orWhere('patient_phone', 'like', "%{$term}%")
                        ->orWhere('service_name', 'like', "%{$term}%");
                });
            }

            $appointments = $query->limit(50)->get();
        }

        return view('livewire.appointments.appointments-manager', [
            'business' => $business,
            'profile' => $profile,
            'canOperateInbox' => $canOperateInbox,
            'counts' => $counts,
            'appointments' => $appointments,
            'hasExternalCalendar' => $hasExternalCalendar,
        ]);
    }

    private function requireInboxOperator(): Business
    {
        $user = Auth::user();
        $business = $user?->currentBusiness();

        if (!$business instanceof Business || !$user?->canOperateInboxFor($business)) {
            abort(403, 'You do not have permission to manage appointments.');
        }

        return $business;
    }
}
