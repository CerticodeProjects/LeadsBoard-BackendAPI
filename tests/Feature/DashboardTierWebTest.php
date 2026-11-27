<?php

namespace Tests\Feature;

use App\Models\Tier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for the internal Blade Admin Tier Management Dashboard.
 *
 * Verifies:
 * - Unauthenticated users are redirected to /login.
 * - Authenticated admin can view the tiers dashboard with summary metrics and table.
 * - Admin can create a new tier from the Blade form submission.
 * - Admin can update an existing tier's limits, flags, and scopes.
 * - Admin receives an error flash when attempting to delete a tier in use.
 * - Admin can delete an unused tier.
 */
class DashboardTierWebTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function unauthenticated_user_is_redirected_to_login(): void
    {
        $response = $this->get('/dashboard/tiers');
        $response->assertRedirect('/login');
    }

    #[Test]
    public function admin_can_view_tiers_dashboard_page(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();

        $response = $this->actingAs($admin)->get('/dashboard/tiers');

        $response->assertStatus(200);
        $response->assertSee('Tier Levels');
        $response->assertSee('Free Client');
        $response->assertSee('Pro / Growth');
        $response->assertSee('Enterprise');
        $response->assertSee('Developer / Internal');
        $response->assertSee('+ Create Tier');
    }

    #[Test]
    public function admin_can_store_new_tier_from_blade_form(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();

        $payload = [
            'slug' => 'starter',
            'name' => 'Starter Growth Plan',
            'rate_limit_per_minute' => 150,
            'daily_request_limit' => 20000,
            'max_keys' => 5,
            'can_export' => '1',
            'scopes' => ['leads:read', 'leads:write', 'tags:read'],
        ];

        $response = $this->actingAs($admin)->post('/dashboard/tiers', $payload);

        $response->assertRedirect('/dashboard/tiers');
        $response->assertSessionHas('success');

        $this->assertDatabaseHas('tiers', [
            'slug' => 'starter',
            'name' => 'Starter Growth Plan',
            'rate_limit_per_minute' => 150,
            'can_export' => 1,
            'can_bulk_operations' => 0,
        ]);

        $starter = Tier::where('slug', 'starter')->firstOrFail();
        $this->assertEquals(3, $starter->scopes()->count());
    }

    #[Test]
    public function admin_can_update_tier_from_blade_form(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        $proTier = Tier::where('slug', 'pro')->firstOrFail();

        $payload = [
            'name' => 'Pro Updated Enterprise Lite',
            'rate_limit_per_minute' => 500,
            'daily_request_limit' => 60000,
            'max_keys' => 12,
            'can_export' => '1',
            'can_bulk_operations' => '1',
            'scopes' => ['leads:read', 'leads:write', 'leads:export', 'tags:read'],
        ];

        $response = $this->actingAs($admin)->put("/dashboard/tiers/{$proTier->id}", $payload);

        $response->assertRedirect('/dashboard/tiers');
        $response->assertSessionHas('success');

        $proTier->refresh();
        $this->assertEquals('Pro Updated Enterprise Lite', $proTier->name);
        $this->assertEquals(500, $proTier->rate_limit_per_minute);
        $this->assertEquals(12, $proTier->max_keys);
        $this->assertTrue((bool) $proTier->can_export);
        $this->assertTrue((bool) $proTier->can_bulk_operations);
        $this->assertEquals(4, $proTier->scopes()->count());
    }

    #[Test]
    public function admin_receives_error_when_deleting_active_tier(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        $freeTier = Tier::where('slug', 'free')->firstOrFail();

        $response = $this->actingAs($admin)->delete("/dashboard/tiers/{$freeTier->id}");

        $response->assertRedirect('/dashboard/tiers');
        $response->assertSessionHas('error');

        $this->assertDatabaseHas('tiers', ['slug' => 'free']);
    }

    #[Test]
    public function admin_can_delete_unused_tier(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        $unusedTier = Tier::factory()->create([
            'slug' => 'temporary-sample',
            'name' => 'Temporary Sample',
        ]);

        $response = $this->actingAs($admin)->delete("/dashboard/tiers/{$unusedTier->id}");

        $response->assertRedirect('/dashboard/tiers');
        $response->assertSessionHas('success');

        $this->assertDatabaseMissing('tiers', ['slug' => 'temporary-sample']);
    }
}