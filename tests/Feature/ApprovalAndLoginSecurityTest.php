<?php

namespace Tests\Feature;

use App\Domains\Inbox\Enums\ApprovalStatus;
use App\Domains\Inbox\Models\ActionApproval;
use App\Domains\Integrations\Enums\AppointmentStatus;
use App\Domains\Integrations\Models\Appointment;
use App\Enums\BusinessRole;
use App\Livewire\Auth\Login;
use App\Livewire\Inbox\TeamInbox;
use App\Models\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Tests\TestCase;

class ApprovalAndLoginSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_an_approval_can_only_be_decided_once(): void
    {
        Http::fake();
        [$operator, $business] = $this->operatorWithBusiness();
        [$appointment, $approval] = $this->pendingBookingApproval($business);

        $this->actingAs($operator);

        Livewire::test(TeamInbox::class)
            ->call('approveAction', $approval->id)
            ->assertSee('Action approved and confirmed.')
            ->call('rejectAction', $approval->id)
            ->assertSee('This request was already approved')
            ->call('approveAction', $approval->id)
            ->assertSee('This request was already approved');

        $approval->refresh();
        $this->assertSame(ApprovalStatus::Approved, $approval->status);
        $this->assertSame(AppointmentStatus::Confirmed, $appointment->fresh()->status);
    }

    public function test_a_rejected_booking_cannot_be_approved_afterwards(): void
    {
        Http::fake();
        [$operator, $business] = $this->operatorWithBusiness();
        [$appointment, $approval] = $this->pendingBookingApproval($business);

        $this->actingAs($operator);

        Livewire::test(TeamInbox::class)
            ->call('rejectAction', $approval->id)
            ->assertSee('Action rejected.')
            ->call('approveAction', $approval->id)
            ->assertSee('This request was already rejected');

        $this->assertSame(ApprovalStatus::Rejected, $approval->fresh()->status);
        $this->assertSame(AppointmentStatus::Cancelled, $appointment->fresh()->status);
    }

    public function test_a_booking_cancelled_elsewhere_cannot_be_approved(): void
    {
        Http::fake();
        [$operator, $business] = $this->operatorWithBusiness();
        [$appointment, $approval] = $this->pendingBookingApproval($business);

        $appointment->update(['status' => AppointmentStatus::Cancelled]);

        $this->actingAs($operator);

        Livewire::test(TeamInbox::class)
            ->call('approveAction', $approval->id)
            ->assertSee('This booking was cancelled');

        $this->assertSame(ApprovalStatus::Pending, $approval->fresh()->status);
        $this->assertSame(AppointmentStatus::Cancelled, $appointment->fresh()->status);
    }

    public function test_sign_in_locks_after_five_failed_attempts_even_with_the_right_password(): void
    {
        $user = User::factory()->create(['email' => 'owner@clinic.test']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            Livewire::test(Login::class)
                ->set('email', 'owner@clinic.test')
                ->set('password', 'wrong-password')
                ->call('authenticate')
                ->assertHasErrors(['email']);
        }

        Livewire::test(Login::class)
            ->set('email', 'owner@clinic.test')
            ->set('password', 'password')
            ->call('authenticate')
            ->assertHasErrors(['email'])
            ->assertSee('Too many sign-in attempts');

        $this->assertGuest();
        $this->assertNotNull($user->fresh());
    }

    public function test_sign_in_limit_per_email_cannot_be_bypassed_by_changing_ip(): void
    {
        User::factory()->create(['email' => 'owner@clinic.test']);

        for ($attempt = 0; $attempt < 10; $attempt++) {
            RateLimiter::hit('login-email:owner@clinic.test', 60);
        }

        Livewire::test(Login::class)
            ->set('email', 'owner@clinic.test')
            ->set('password', 'password')
            ->call('authenticate')
            ->assertSee('Too many sign-in attempts');

        $this->assertGuest();
    }

    public function test_successful_sign_in_still_works_and_clears_failed_attempts(): void
    {
        User::factory()->create(['email' => 'owner@clinic.test']);

        Livewire::test(Login::class)
            ->set('email', 'owner@clinic.test')
            ->set('password', 'wrong-password')
            ->call('authenticate');

        Livewire::test(Login::class)
            ->set('email', 'owner@clinic.test')
            ->set('password', 'password')
            ->call('authenticate')
            ->assertHasNoErrors();

        $this->assertAuthenticated();
        $this->assertSame(0, RateLimiter::attempts('login-email:owner@clinic.test'));
    }

    /**
     * @return array{0: User, 1: Business}
     */
    private function operatorWithBusiness(): array
    {
        $operator = User::factory()->create();
        $business = Business::factory()->create();
        $business->users()->attach($operator->id, ['role' => BusinessRole::Operator->value]);

        return [$operator, $business];
    }

    /**
     * @return array{0: Appointment, 1: ActionApproval}
     */
    private function pendingBookingApproval(Business $business): array
    {
        $appointment = Appointment::query()->create([
            'business_id' => $business->id,
            'reference_code' => 'APT-SEC001',
            'patient_name' => 'Asha Rao',
            'patient_phone' => '+15551112222',
            'service_name' => 'Dental Checkup',
            'scheduled_date' => now()->addDays(2)->toDateString(),
            'scheduled_time' => '10:00',
            'status' => AppointmentStatus::PendingApproval,
        ]);

        $approval = ActionApproval::factory()->create([
            'business_id' => $business->id,
            'appointment_id' => $appointment->id,
        ]);

        return [$appointment, $approval];
    }
}
