<?php

namespace Tests\Feature;

use App\Models\ApiScope;
use App\Models\Tier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for Admin Tier REST API (AdminTierController).
 *
 * Verifies:
 * - Gating: guests get 401, non-admin users get 403.
 * - Index: lists all tiers with scopes and subscription/API key counts.
 * - Show: returns single tier details with scopes and field restrictions.
 * - Store: validates inputs, creates tier atomically with scopes and field restrictions (201).
 * - Store validation: rejects invalid data (slug uniqueness, bounds, scope existence) with 422.
 * - Update: updates attributes and re-syncs scopes and field restrictions (200).
 * - Destroy guard: returns 409 when attempting to delete tier with active subscriptions or keys.
 * - Destroy success: deletes unused tier (200).
 */
class AdminTierControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function guest_cannot_access_admin_tier_endpoints(): void
    {
        $response = $this->getJson('/api/v1/admin/tiers');
        $response->assertStatus(401);
    }

    #[Test]
    public function non_admin_client_cannot_access_admin_tier_endpoints(): void
    {
        $freeUser = User::where('email', 'free@leadsboard.local')->firstOrFail();
        Sanctum::actingAs($freeUser);

        $response = $this->getJson('/api/v1/admin/tiers');
        $response->assertStatus(403);
    }

    #[Test]
    public function admin_can_list_all_tiers_with_counts_and_scopes(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $response = $this->getJson('/api/v1/admin/tiers');

        $response->assertStatus(200);
        $response->assertJsonStructure([
            'data' => [
                '*' => [
                    'id',
                    'slug',
                    'name',
                    'rate_limit_per_minute',
                    'daily_request_limit',
                    'max_keys',
                    'can_export',
                    'can_bulk_operations',
                    'scopes',
                    'subscriptions_count',
                    'api_keys_count',
                ],
            ],
            'meta' => [
                'total',
            ],
        ]);

        $slugs = collect($response->json('data'))->pluck('slug')->all();
        $this->assertContains('free', $slugs);
        $this->assertContains('pro', $slugs);
        $this->assertContains('enterprise', $slugs);
        $this->assertContains('developer', $slugs);
    }

    #[Test]
    public function admin_can_view_single_tier(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $freeTier = Tier::where('slug', 'free')->firstOrFail();

        $response = $this->getJson("/api/v1/admin/tiers/{$freeTier->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('data.slug', 'free');
        $response->assertJsonPath('data.name', 'Free Client');
        $response->assertJsonStructure([
            'data' => [
                'id',
                'slug',
                'name',
                'rate_limit_per_minute',
                'daily_request_limit',
                'max_keys',
                'can_export',
                'can_bulk_operations',
                'scopes',
                'field_restrictions',
                'subscriptions_count',
                'api_keys_count',
            ],
        ]);
    }

    #[Test]
    public function admin_can_create_new_tier_with_validation(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $payload = [
            'slug' => 'starter',
            'name' => 'Starter Tier',
            'rate_limit_per_minute' => 120,
            'daily_request_limit' => 15000,
            'max_keys' => 4,
            'can_export' => true,
            'can_bulk_operations' => false,
            'scopes' => ['leads:read', 'leads:write', 'tags:read'],
            'field_restrictions' => [
                [
                    'resource' => 'leads',
                    'field_name' => 'contact_number',
                    'restriction_type' => 'mask_null',
                ],
            ],
        ];

        $response = $this->postJson('/api/v1/admin/tiers', $payload);

        $response->assertStatus(201);
        $response->assertJsonPath('data.slug', 'starter');
        $response->assertJsonPath('data.name', 'Starter Tier');

        $this->assertDatabaseHas('tiers', [
            'slug' => 'starter',
            'rate_limit_per_minute' => 120,
            'max_keys' => 4,
        ]);

        $created = Tier::where('slug', 'starter')->firstOrFail();
        $this->assertEquals(3, $created->scopes()->count());
        $this->assertEquals(1, $created->fieldRestrictions()->count());
    }

    #[Test]
    public function admin_create_tier_fails_with_invalid_data(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        Sanctum::actingAs($admin);

        // Duplicate slug
        $response = $this->postJson('/api/v1/admin/tiers', [
            'slug' => 'free',
            'name' => 'Duplicate Free',
            'rate_limit_per_minute' => 60,
            'daily_request_limit' => 5000,
            'max_keys' => 3,
        ]);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['slug']);

        // Negative numbers and non-existent scopes
        $response = $this->postJson('/api/v1/admin/tiers', [
            'slug' => 'invalid-limits',
            'name' => 'Invalid Tier',
            'rate_limit_per_minute' => -10,
            'daily_request_limit' => -50,
            'max_keys' => 0,
            'scopes' => ['non_existent_scope_xyz'],
        ]);
        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['rate_limit_per_minute', 'daily_request_limit', 'max_keys', 'scopes.0']);
    }

    #[Test]
    public function admin_can_update_existing_tier_quotas_and_scopes(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $proTier = Tier::where('slug', 'pro')->firstOrFail();

        $payload = [
            'name' => 'Pro Plus Plan',
            'rate_limit_per_minute' => 450,
            'daily_request_limit' => 75000,
            'max_keys' => 15,
            'can_export' => true,
            'can_bulk_operations' => true,
            'scopes' => ['leads:read', 'leads:write', 'leads:export', 'tags:read', 'tags:write'],
        ];

        $response = $this->putJson("/api/v1/admin/tiers/{$proTier->id}", $payload);

        $response->assertStatus(200);
        $response->assertJsonPath('data.name', 'Pro Plus Plan');
        $response->assertJsonPath('data.rate_limit_per_minute', 450);
        $response->assertJsonPath('data.max_keys', 15);

        $proTier->refresh();
        $this->assertEquals('Pro Plus Plan', $proTier->name);
        $this->assertEquals(450, $proTier->rate_limit_per_minute);
        $this->assertEquals(5, $proTier->scopes()->count());
    }

    #[Test]
    public function admin_cannot_delete_tier_with_active_subscriptions(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $freeTier = Tier::where('slug', 'free')->firstOrFail();

        $response = $this->deleteJson("/api/v1/admin/tiers/{$freeTier->id}");

        $response->assertStatus(409);
        $response->assertJsonPath('error', 'tier_in_use');

        $this->assertDatabaseHas('tiers', ['slug' => 'free']);
    }

    #[Test]
    public function admin_can_delete_unused_tier(): void
    {
        $admin = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        Sanctum::actingAs($admin);

        $unusedTier = Tier::factory()->create([
            'slug' => 'obsolete-tier',
            'name' => 'Obsolete Tier',
        ]);

        $response = $this->deleteJson("/api/v1/admin/tiers/{$unusedTier->id}");

        $response->assertStatus(200);
        $response->assertJsonPath('success', true);

        $this->assertDatabaseMissing('tiers', ['slug' => 'obsolete-tier']);
    }
}

