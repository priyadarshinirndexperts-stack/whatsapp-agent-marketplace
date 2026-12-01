<?php

namespace Tests\Feature;

use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Enums\BusinessRole;
use App\Livewire\Admin\PlatformOverview;
use App\Livewire\Appointments\AppointmentsManager;
use App\Livewire\Auth\Login;
use App\Models\Business;
use App\Models\User;
use Database\Seeders\AgentTemplateSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PlatformAdminAndRoleDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_non_admin_users_cannot_access_platform_admin_portal(): void
    {
        $clientUser = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($clientUser->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($clientUser)
            ->get(route('admin.overview'))
            ->assertForbidden();
    }

    public function test_super_admin_logs_in_to_admin_portal_and_sees_all_businesses_and_data(): void
    {
        $this->seed(AgentTemplateSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create([
            'password' => 'secret-admin',
        ]);

        $clinic = Business::factory()->create(['name' => 'Demo Care Clinic', 'industry' => 'Healthcare & Clinics']);
        $realty = Business::factory()->create(['name' => 'Horizon Realty Group', 'industry' => 'Real Estate']);

        WhatsAppAccount::factory()->create([
            'business_id' => $clinic->id,
            'display_phone_number' => '+1 555 111 2222',
        ]);

        Appointment::query()->create([
            'business_id' => $realty->id,
            'reference_code' => 'APT-REAL01',
            'patient_name' => 'Aman Verma',
            'patient_phone' => '+15553334444',
            'service_name' => '2BHK Site Visit',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '11:30',
            'status' => AppointmentStatus::Confirmed,
        ]);

        Livewire::test(Login::class)
            ->set('email', $superAdmin->email)
            ->set('password', 'secret-admin')
            ->call('authenticate')
            ->assertRedirect(route('admin.overview'));

        $this->actingAs($superAdmin);

        Livewire::test(PlatformOverview::class)
            ->assertSee('Demo Care Clinic')
            ->assertSee('Horizon Realty Group')
            ->call('setTab', 'whatsapp')
            ->assertSee('+1 555 111 2222')
            ->call('setTab', 'activity')
            ->assertSee('APT-REAL01')
            ->call('setTab', 'agents')
            ->assertSee('Patient Care & Scheduling Agent')
            ->assertDontSee('Clinic Information Agent')
            ->assertDontSee('Patient Enquiry Agent');

        $template = AgentTemplate::query()->where('slug', 'property-lead-agent')->firstOrFail();

        Livewire::test(PlatformOverview::class)
            ->call('setTab', 'agents')
            ->call('toggleTemplateStatus', $template->id);

        $this->assertFalse($template->fresh()->is_active);
    }

    public function test_client_dashboard_adapts_by_business_industry(): void
    {
        $this->seed(AgentTemplateSeeder::class);

        $clinicOwner = User::factory()->create();
        $clinic = Business::factory()->create(['name' => 'CarePlus Clinic', 'industry' => 'Healthcare & Clinics']);
        $clinic->users()->attach($clinicOwner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($clinicOwner)
            ->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Clinic Appointments')
            ->assertSee('Clinic Info &amp; Doctors', false)
            ->assertSee('Ready-to-Use Healthcare &amp; Clinics Agents', false);

        $realtyOwner = User::factory()->create();
        $realty = Business::factory()->create(['name' => 'Horizon Realty', 'industry' => 'Real Estate']);
        $realty->users()->attach($realtyOwner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($realtyOwner)
            ->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Site Visits &amp; Leads', false)
            ->assertSee('Listings &amp; Pricing Hub', false)
            ->assertSee('Ready-to-Use Real Estate Agents', false)
            ->assertSee('Property Lead Agent');
    }

    public function test_operator_role_sees_daily_operations_view_without_setup_menus(): void
    {
        $operator = User::factory()->create();
        $clinic = Business::factory()->create(['name' => 'Demo Care Clinic', 'industry' => 'Healthcare & Clinics']);
        $clinic->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        $this->actingAs($operator)
            ->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('Operator View')
            ->assertSee('Today at Your Clinic Desk')
            ->assertDontSee('Setup &amp; Marketplace', false)
            ->assertDontSee(route('marketplace.index'))
            ->assertDontSee('WhatsApp Channel')
            ->assertDontSee('+ Install Agent')
            ->assertDontSee('All Platform Data');
    }

    public function test_appointments_menu_routes_to_dedicated_appointments_page(): void
    {
        $owner = User::factory()->create();
        $clinic = Business::factory()->create(['name' => 'CarePlus Clinic', 'industry' => 'Healthcare & Clinics']);
        $clinic->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $appointment = Appointment::query()->create([
            'business_id' => $clinic->id,
            'reference_code' => 'APT-901',
            'patient_name' => 'Neha Gupta',
            'patient_phone' => '+15551110000',
            'service_name' => 'General Consultation',
            'scheduled_date' => now()->addDay()->toDateString(),
            'scheduled_time' => '10:00',
            'status' => AppointmentStatus::PendingApproval,
        ]);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee(route('appointments.index'))
            ->assertSee('Clinic Appointments')
            ->assertSee('Website Widget');

        $this->actingAs($owner)
            ->get(route('appointments.index'))
            ->assertOk()
            ->assertSee('Clinic Appointments')
            ->assertSee('APT-901')
            ->assertSee('Neha Gupta')
            ->assertDontSee('Add a WhatsApp Button to Your Website');

        Livewire::test(AppointmentsManager::class)
            ->call('confirmAppointment', $appointment->id)
            ->assertSee('Appointment APT-901 confirmed.');

        $this->assertSame(AppointmentStatus::Confirmed, $appointment->fresh()->status);
    }
}
