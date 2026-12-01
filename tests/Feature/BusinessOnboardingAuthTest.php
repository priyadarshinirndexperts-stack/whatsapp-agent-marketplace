<?php

namespace Tests\Feature;

use App\Enums\BusinessRole;
use App\Livewire\Auth\Login;
use App\Livewire\Auth\Register;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BusinessOnboardingAuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_from_protected_workspace_routes(): void
    {
        $this->get('/dashboard')->assertRedirect(route('login'));
        $this->get('/whatsapp')->assertRedirect(route('login'));
    }

    public function test_user_can_register_and_provision_a_business_workspace(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Dr. Sarah Khan')
            ->set('email', 'sarah@horizonclinic.test')
            ->set('businessName', 'Horizon Dental Clinic')
            ->set('industry', 'Healthcare & Clinics')
            ->set('password', 'Password123!')
            ->set('password_confirmation', 'Password123!')
            ->call('register')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();

        $user = User::query()->where('email', 'sarah@horizonclinic.test')->firstOrFail();
        $business = Business::query()->where('name', 'Horizon Dental Clinic')->firstOrFail();

        $this->assertSame(BusinessRole::Owner, $user->roleFor($business));
        $this->assertSame($business->id, session('current_business_id'));
    }

    public function test_existing_user_can_log_in_and_view_dashboard(): void
    {
        $user = User::factory()->create([
            'password' => 'secret-pass',
        ]);

        $business = Business::factory()->create([
            'name' => 'CarePlus Medical',
        ]);
        $business->users()->attach($user->id, ['role' => BusinessRole::Owner->value]);

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'secret-pass')
            ->call('authenticate')
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertStatus(200)
            ->assertSee('CarePlus Medical');
    }
}
