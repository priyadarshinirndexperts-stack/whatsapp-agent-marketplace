<?php

namespace Tests\Feature;

use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Domains\Marketplace\Enums\InstalledAgentStatus;
use App\Domains\Marketplace\Models\AgentTemplate;
use App\Domains\Marketplace\Models\InstalledAgent;
use App\Domains\WhatsApp\Models\WhatsAppAccount;
use App\Enums\BusinessRole;
use App\Livewire\Admin\PlatformOverview;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Livewire\Layout\NotificationBell;
use App\Livewire\Marketplace\AgentDetail;
use App\Livewire\Team\TeamManager;
use App\Models\Business;
use App\Models\User;
use App\Services\RoleAccessService;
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

        $this->actingAs($clientUser)
            ->get(route('admin.products'))
            ->assertForbidden();

        $this->actingAs($clientUser)
            ->get(route('admin.users'))
            ->assertForbidden();

        $this->actingAs($clientUser)
            ->get(route('admin.whatsapp'))
            ->assertForbidden();
    }

    public function test_super_admin_logs_in_to_admin_portal_and_sees_all_businesses_and_data(): void
    {
        $this->seed(AgentTemplateSeeder::class);

        $superAdmin = User::factory()->superAdmin()->create([
            'password' => 'secret-admin',
        ]);

        $clinicOwner = User::factory()->create(['name' => 'Dr. Maya Rao', 'email' => 'maya@clinic.test']);
        $clinic = Business::factory()->create(['name' => 'Demo Care Clinic', 'industry' => 'Healthcare & Clinics']);
        $clinic->users()->attach($clinicOwner->id, ['role' => BusinessRole::Owner->value]);
        $realty = Business::factory()->create(['name' => 'Horizon Realty Group', 'industry' => 'Real Estate']);

        $template = AgentTemplate::query()->where('slug', 'property-lead-agent')->firstOrFail();

        InstalledAgent::query()->create([
            'business_id' => $clinic->id,
            'agent_template_id' => $template->id,
            'name' => 'Clinic Front Desk Agent',
            'status' => InstalledAgentStatus::Active,
            'config' => [],
            'activated_at' => now(),
        ]);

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
            ->assertSee('Dr. Maya Rao')
            ->assertDontSee('APT-REAL01')
            ->assertDontSee('Aman Verma')
            ->assertDontSee('Roles &amp; Access', false)
            ->assertDontSee('Runtime Health')
            ->assertDontSee('Recent Agent Task Runs')
            ->call('setTab', 'whatsapp')
            ->assertSee('+1 555 111 2222')
            ->assertDontSee('Recent Platform Webhook Events')
            ->call('setTab', 'users')
            ->assertSee('maya@clinic.test')
            ->assertSee('Property Lead Agent')
            ->call('setTab', 'agents')
            ->assertSee('Patient Care & Scheduling Agent')
            ->assertSee('Clinic Front Desk Agent')
            ->assertDontSee('Clinic Information Agent')
            ->assertDontSee('Patient Enquiry Agent');

        Livewire::test(PlatformOverview::class)
            ->call('setTab', 'agents')
            ->call('toggleTemplateStatus', $template->id);

        $this->assertFalse($template->fresh()->is_active);

        $this->get(route('admin.overview'))
            ->assertOk()
            ->assertSee('Client Accounts')
            ->assertSee('Products &amp; Installs', false)
            ->assertSee('Users &amp; Products', false)
            ->assertSee('WhatsApp Lines')
            ->assertSee('All Client Accounts');

        $this->get(route('admin.products'))
            ->assertOk()
            ->assertSee('Product Installations by Account')
            ->assertSee('Clinic Front Desk Agent');

        $this->get(route('admin.users'))
            ->assertOk()
            ->assertSee('Registered Users &amp; Installed Products', false)
            ->assertSee('maya@clinic.test');

        $this->get(route('admin.whatsapp'))
            ->assertOk()
            ->assertSee('+1 555 111 2222');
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
            ->assertSee('WhatsApp Conversations')
            ->assertSee('Clinic Info &amp; Doctors', false)
            ->assertSee('Ready-to-Use Healthcare &amp; Clinics Agents', false);

        $realtyOwner = User::factory()->create();
        $realty = Business::factory()->create(['name' => 'Horizon Realty', 'industry' => 'Real Estate']);
        $realty->users()->attach($realtyOwner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($realtyOwner)
            ->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('WhatsApp Conversations')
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
            ->assertDontSee('Client Accounts')
            ->assertDontSee('Platform Admin');
    }

    public function test_calendar_and_appointments_routes_are_removed_from_workspace(): void
    {
        $owner = User::factory()->create();
        $clinic = Business::factory()->create(['name' => 'CarePlus Clinic', 'industry' => 'Healthcare & Clinics']);
        $clinic->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);

        $this->actingAs($owner)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('WhatsApp Conversations')
            ->assertSee('Website Widget')
            ->assertDontSee('Calendar &amp; Integrations', false);

        $this->actingAs($owner)->get('/appointments')->assertNotFound();
        $this->actingAs($owner)->get('/calendar-sync')->assertNotFound();
    }

    public function test_only_workspace_owner_can_configure_role_access_permissions(): void
    {
        $owner = User::factory()->create();
        $admin = User::factory()->create();
        $viewer = User::factory()->create();

        $business = Business::factory()->create(['name' => 'Clinic Alpha']);
        $business->users()->attach($owner->id, ['role' => BusinessRole::Owner->value]);
        $business->users()->attach($admin->id, ['role' => BusinessRole::Admin->value]);
        $business->users()->attach($viewer->id, ['role' => BusinessRole::Viewer->value]);

        // Admin can view /team but cannot customize role permissions
        $this->actingAs($admin);
        Livewire::test(TeamManager::class)
            ->set('roleMatrix.viewer.' . RoleAccessService::PERMISSION_OPERATE_INBOX, true)
            ->call('saveRoleAccess')
            ->assertSee('Only a workspace Owner can customize role permissions.');

        $this->assertFalse($viewer->fresh()->canOperateInboxFor($business->fresh()));

        // Owner customizes workspace role access in /team (revokes Viewer analytics, grants inbox)
        $this->actingAs($owner);
        Livewire::test(TeamManager::class)
            ->set('roleMatrix.viewer.' . RoleAccessService::PERMISSION_VIEW_ANALYTICS, false)
            ->set('roleMatrix.viewer.' . RoleAccessService::PERMISSION_OPERATE_INBOX, true)
            ->call('saveRoleAccess')
            ->assertSee('Workspace role access settings updated.');

        $this->assertFalse($viewer->fresh()->canViewAnalyticsFor($business->fresh()));
        $this->assertTrue($viewer->fresh()->canOperateInboxFor($business->fresh()));

        $this->actingAs($viewer)
            ->get(route('analytics.index'))
            ->assertForbidden();

        // Owner can reset back to default permissions
        $this->actingAs($owner);
        Livewire::test(TeamManager::class)
            ->call('resetRoleAccess')
            ->assertSee('Workspace role access reset to default permissions.');

        $this->assertTrue($viewer->fresh()->canViewAnalyticsFor($business->fresh()));
        $this->assertFalse($viewer->fresh()->canOperateInboxFor($business->fresh()));

        $this->actingAs($viewer)
            ->get(route('analytics.index'))
            ->assertOk();
    }

    public function test_platform_admin_receives_notifications_for_new_registrations_installs_and_new_users(): void
    {
        $this->seed(AgentTemplateSeeder::class);
        $superAdmin = User::factory()->superAdmin()->create();

        // 1. New client registration triggers platform admin notification
        Livewire::test(Register::class)
            ->set('name', 'Rohan Mehta')
            ->set('email', 'rohan@brightclinic.test')
            ->set('businessName', 'Bright Smile Clinic')
            ->set('industry', 'Healthcare & Clinics')
            ->set('password', 'Str0ng-Passw0rd!')
            ->set('password_confirmation', 'Str0ng-Passw0rd!')
            ->call('register')
            ->assertRedirect(route('dashboard'));

        $clientOwner = User::query()->where('email', 'rohan@brightclinic.test')->firstOrFail();

        // Client owner does not receive platform admin notifications
        $this->actingAs($clientOwner);
        Livewire::test(NotificationBell::class)
            ->assertDontSee('New client registered: Bright Smile Clinic');

        // 2. Installing an agent template notifies platform admin
        $this->actingAs($clientOwner);
        Livewire::test(AgentDetail::class, ['slug' => 'clinic-appointment-agent'])
            ->call('installAgent')
            ->assertHasNoErrors();

        // 3. Creating a new staff member notifies platform admin
        $this->actingAs($clientOwner);
        Livewire::test(TeamManager::class)
            ->set('inviteName', 'Neha Reception')
            ->set('inviteEmail', 'neha@brightclinic.test')
            ->set('inviteRole', BusinessRole::Operator->value)
            ->call('inviteMember')
            ->assertHasNoErrors();

        // Super admin sees all 3 notifications in NotificationBell and opening redirects to /admin*
        $this->actingAs($superAdmin);
        $bell = Livewire::test(NotificationBell::class)
            ->assertSee('New client registered: Bright Smile Clinic')
            ->assertSee('Product installed: Patient Care &amp; Scheduling Agent', false)
            ->assertSee('New user created: neha@brightclinic.test');

        $registrationNotif = $superAdmin->fresh()->unreadNotifications()
            ->get()
            ->first(fn($n) => ($n->data['category'] ?? null) === 'platform_registration');

        $this->assertNotNull($registrationNotif);

        $bell->call('openNotification', $registrationNotif->id)
            ->assertRedirect(route('admin.overview'));
    }
}
