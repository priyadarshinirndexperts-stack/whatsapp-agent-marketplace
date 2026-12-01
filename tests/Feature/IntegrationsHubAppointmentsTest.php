<?php

namespace Tests\Feature;

use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Enums\BusinessRole;
use App\Livewire\Integrations\IntegrationsHub;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class IntegrationsHubAppointmentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_integrations_hub_manages_appointments_and_webhooks(): void
    {
        Http::fake();
        $owner = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $appointment = Appointment::query()->create([
            'business_id' => $business->id,
            'reference_code' => 'APT-999111',
            'patient_name' => 'John Doe',
            'patient_phone' => '+15551234567',
            'service_name' => 'General Physician Consultation',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '09:30',
            'status' => AppointmentStatus::PendingApproval,
        ]);

        $this->actingAs($owner);

        Livewire::test(IntegrationsHub::class)
            ->assertSee('APT-999111')
            ->set('crmWebhookUrl', 'https://crm.example.com/hook')
            ->call('saveCrmWebhook')
            ->assertSee('Website / CRM webhook saved with HMAC signing secret.')
            ->call('confirmAppointment', $appointment->id)
            ->assertSee('confirmed');

        $this->assertSame(AppointmentStatus::Confirmed, $appointment->fresh()->status);
        $this->assertDatabaseHas('business_integrations', [
            'business_id' => $business->id,
            'provider' => 'webhook_crm',
        ]);
    }
}
