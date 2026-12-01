<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Root URL redirects guests straight to the login screen and signed-in users to their workspace.
     */
    public function test_the_application_redirects_root_straight_into_the_product(): void
    {
        $this->get('/')->assertRedirect(route('login'));

        $clientUser = User::factory()->create();
        $this->actingAs($clientUser)
            ->get('/')
            ->assertRedirect(route('dashboard'));

        $superAdmin = User::factory()->create(['is_super_admin' => true]);
        $this->actingAs($superAdmin)
            ->get('/')
            ->assertRedirect(route('admin.overview'));
    }
}
