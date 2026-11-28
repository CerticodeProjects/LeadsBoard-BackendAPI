<?php

namespace Tests\Feature;

use App\Exceptions\TierInUseException;
use App\Models\ApiKey;
use App\Models\ApiScope;
use App\Models\Subscription;
use App\Models\Tier;
use App\Models\User;
use App\Services\TierService;
use Database\Seeders\TierAndScopeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tests for TierService domain logic, TierFactory, and User::assignTier().
 *
 * Covers:
 * - Atomic tier creation with scope attachment and field restriction seeding
 * - Atomic tier update with scope sync and cache invalidation
 * - Delete safety: cannot delete tiers bound to active subscriptions or API keys
 * - Delete success for unreferenced tiers
 * - User::assignTier() cancels prior subscription and activates the new one
 * - TierFactory produces valid Tier instances with correct states
 *
 * TDD RED phase: Defines the full contract for Phase 1 implementation.
 */
class TierServiceTest extends TestCase
{
    use RefreshDatabase;

    private TierService $tierService;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TierAndScopeSeeder::class);
        $this->tierService = app(TierService::class);
    }

    // ── 1. Tier Creation ────────────────────────────────────────────

    #[Test]
    public function can_create_tier_with_scopes_and_field_restriction_atomically(): void
    {
        $result = $this->tierService->createTier([
            'slug'                   => 'starter',
            'name'                   => 'Starter Tier',
            'rate_limit_per_minute'  => 150,
            'daily_request_limit'    => 20000,
            'max_keys'               => 5,
            'can_export'             => true,
            'can_bulk_operations'    => false,
            'scopes'                 => ['leads:read', 'leads:write', 'tags:read', 'stats:read'],
            'field_restrictions'     => [
                ['resource' => 'leads', 'field_name' => 'contact_number', 'restriction_type' => 'mask_null'],
            ],
        ]);

        $this->assertInstanceOf(Tier::class, $result);
        $this->assertDatabaseHas('tiers', ['slug' => 'starter', 'name' => 'Starter Tier']);

        // Scopes assigned via tier_scopes pivot
        $this->assertEquals(4, $result->scopes()->count());
        $this->assertTrue($result->scopes()->where('name', 'leads:read')->exists());
        $this->assertTrue($result->scopes()->where('name', 'leads:write')->exists());
        $this->assertFalse($result->scopes()->where('name', 'leads:delete')->exists());

        // Field restriction created
        $this->assertDatabaseHas('tier_field_restrictions', [
            'tier_id'          => $result->id,
            'resource'         => 'leads',
            'field_name'       => 'contact_number',
            'restriction_type' => 'mask_null',
        ]);
    }

    #[Test]
    public function create_tier_requires_unique_slug(): void
    {
        $this->expectException(\Illuminate\Validation\ValidationException::class);

        $this->tierService->createTier([
            'slug'                  => 'free',   // already exists in TierAndScopeSeeder
            'name'                  => 'Duplicate Free',
            'rate_limit_per_minute' => 60,
            'daily_request_limit'   => 5000,
            'max_keys'              => 3,
            'can_export'            => false,
            'can_bulk_operations'   => false,
        ]);
    }

    #[Test]
    public function create_tier_without_scopes_creates_tier_with_no_scope_assignments(): void
    {
        $tier = $this->tierService->createTier([
            'slug'                  => 'readonly_custom',
            'name'                  => 'Read Only Custom',
            'rate_limit_per_minute' => 30,
            'daily_request_limit'   => 1000,
            'max_keys'              => 2,
            'can_export'            => false,
            'can_bulk_operations'   => false,
        ]);

        $this->assertDatabaseHas('tiers', ['slug' => 'readonly_custom']);
        $this->assertEquals(0, $tier->scopes()->count());
    }

    // ── 2. Tier Updates ─────────────────────────────────────────────

    #[Test]
    public function can_update_tier_attributes_and_sync_scopes(): void
    {
        $tier = $this->tierService->createTier([
            'slug'                  => 'growth',
            'name'                  => 'Growth Plan',
            'rate_limit_per_minute' => 200,
            'daily_request_limit'   => 30000,
            'max_keys'              => 8,
            'can_export'            => false,
            'can_bulk_operations'   => false,
            'scopes'                => ['leads:read', 'tags:read'],
        ]);

        $updated = $this->tierService->updateTier($tier, [
            'name'                  => 'Growth Plan v2',
            'rate_limit_per_minute' => 400,
            'can_export'            => true,
            'scopes'                => ['leads:read', 'leads:write', 'leads:export', 'tags:read', 'stats:read'],
        ]);

        $this->assertInstanceOf(Tier::class, $updated);
        $this->assertEquals('Growth Plan v2', $updated->name);
        $this->assertEquals(400, $updated->rate_limit_per_minute);
        $this->assertTrue($updated->can_export);
        $this->assertEquals(5, $updated->scopes()->count());
        $this->assertTrue($updated->scopes()->where('name', 'leads:export')->exists());
        // Previously had tags:read, still has it
        $this->assertTrue($updated->scopes()->where('name', 'tags:read')->exists());
        // Synced means no longer has only 2 scopes — now has 5
    }

    #[Test]
    public function update_tier_syncs_field_restrictions(): void
    {
        $tier = $this->tierService->createTier([
            'slug'                  => 'limited',
            'name'                  => 'Limited Tier',
            'rate_limit_per_minute' => 50,
            'daily_request_limit'   => 2000,
            'max_keys'              => 2,
            'can_export'            => false,
            'can_bulk_operations'   => false,
            'scopes'                => ['leads:read'],
            'field_restrictions'    => [
                ['resource' => 'leads', 'field_name' => 'contact_number', 'restriction_type' => 'mask_null'],
            ],
        ]);

        $this->assertEquals(1, $tier->fieldRestrictions()->count());

        // Update: remove all field restrictions
        $updated = $this->tierService->updateTier($tier, [
            'field_restrictions' => [],
        ]);

        $this->assertEquals(0, $updated->fieldRestrictions()->count());
        $this->assertDatabaseMissing('tier_field_restrictions', ['tier_id' => $tier->id]);
    }

    // ── 3. Tier Deletion Safety ─────────────────────────────────────

    #[Test]
    public function cannot_delete_tier_with_active_subscriptions(): void
    {
        $freeTier = Tier::where('slug', 'free')->first();
        $user = User::factory()->create(['role' => 'client']);
        Subscription::create([
            'user_id'   => $user->id,
            'tier_id'   => $freeTier->id,
            'status'    => 'active',
            'starts_at' => now(),
        ]);

        $this->expectException(TierInUseException::class);
        $this->tierService->deleteTier($freeTier);
    }

    #[Test]
    public function cannot_delete_tier_with_active_api_keys(): void
    {
        $tier = $this->tierService->createTier([
            'slug'                  => 'todelete_withkeys',
            'name'                  => 'Tier With Keys',
            'rate_limit_per_minute' => 60,
            'daily_request_limit'   => 1000,
            'max_keys'              => 2,
            'can_export'            => false,
            'can_bulk_operations'   => false,
        ]);

        // Create an API key bound to this tier
        ApiKey::create([
            'tier_id'            => $tier->id,
            'name'               => 'Orphan Key',
            'key_type'           => 'secret',
            'key'                => hash('sha256', 'some_unique_key_value_x1'),
            'plain_text_prefix'  => 'lb_sec_xxx',
            'is_active'          => true,
        ]);

        $this->expectException(TierInUseException::class);
        $this->tierService->deleteTier($tier);
    }

    #[Test]
    public function can_delete_unreferenced_tier(): void
    {
        $tier = $this->tierService->createTier([
            'slug'                  => 'todelete_clean',
            'name'                  => 'Clean Unused Tier',
            'rate_limit_per_minute' => 60,
            'daily_request_limit'   => 1000,
            'max_keys'              => 2,
            'can_export'            => false,
            'can_bulk_operations'   => false,
            'scopes'                => ['leads:read'],
        ]);

        $tierId = $tier->id;
        $result = $this->tierService->deleteTier($tier);

        $this->assertTrue($result);
        $this->assertDatabaseMissing('tiers', ['id' => $tierId]);
        $this->assertDatabaseMissing('tier_scopes', ['tier_id' => $tierId]);
    }

    // ── 4. User::assignTier() ───────────────────────────────────────

    #[Test]
    public function user_assign_tier_by_slug_creates_active_subscription(): void
    {
        $user = User::factory()->create(['role' => 'client']);
        $this->assertNull($user->subscriptions()->where('status', 'active')->first());

        $subscription = $user->assignTier('pro');

        $this->assertInstanceOf(Subscription::class, $subscription);
        $this->assertEquals('active', $subscription->status);
        $this->assertEquals('pro', $subscription->tier->slug);
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'tier_id' => Tier::where('slug', 'pro')->value('id'),
            'status'  => 'active',
        ]);
    }

    #[Test]
    public function user_assign_tier_cancels_prior_subscription_before_assigning_new(): void
    {
        $user = User::factory()->create(['role' => 'client']);
        $freeTier = Tier::where('slug', 'free')->first();
        $proTier = Tier::where('slug', 'pro')->first();

        // Start on free
        Subscription::create([
            'user_id'   => $user->id,
            'tier_id'   => $freeTier->id,
            'status'    => 'active',
            'starts_at' => now(),
        ]);

        $this->assertEquals(1, $user->subscriptions()->where('status', 'active')->count());

        // Upgrade to pro
        $user->assignTier('pro');

        $user->refresh();
        $this->assertEquals(1, $user->subscriptions()->where('status', 'active')->count());
        $activeSubscription = $user->subscriptions()->where('status', 'active')->first();
        $this->assertEquals($proTier->id, $activeSubscription->tier_id);

        // Old free subscription is cancelled
        $this->assertDatabaseHas('subscriptions', [
            'user_id' => $user->id,
            'tier_id' => $freeTier->id,
            'status'  => 'cancelled',
        ]);
    }

    #[Test]
    public function user_assign_tier_accepts_tier_model_instance(): void
    {
        $user = User::factory()->create(['role' => 'client']);
        $enterprise = Tier::where('slug', 'enterprise')->first();

        $subscription = $user->assignTier($enterprise);

        $this->assertEquals($enterprise->id, $subscription->tier_id);
        $this->assertEquals('active', $subscription->status);
    }

    #[Test]
    public function user_get_tier_reflects_new_assignment_immediately(): void
    {
        $user = User::factory()->create(['role' => 'client']);

        // No subscription yet — falls back to free
        $this->assertEquals('free', $user->getTier()->slug);

        $user->assignTier('enterprise');
        $user->refresh();

        $this->assertEquals('enterprise', $user->getTier()->slug);
    }

    // ── 5. TierFactory ──────────────────────────────────────────────

    #[Test]
    public function tier_factory_creates_valid_tier_with_default_state(): void
    {
        $tier = Tier::factory()->create();

        $this->assertInstanceOf(Tier::class, $tier);
        $this->assertNotEmpty($tier->slug);
        $this->assertNotEmpty($tier->name);
        $this->assertGreaterThan(0, $tier->rate_limit_per_minute);
        $this->assertGreaterThan(0, $tier->daily_request_limit);
        $this->assertGreaterThan(0, $tier->max_keys);
    }

    #[Test]
    public function tier_factory_free_state_returns_correct_attributes(): void
    {
        $tier = Tier::factory()->free()->make();

        $this->assertEquals('free', $tier->slug);
        $this->assertEquals(60, $tier->rate_limit_per_minute);
        $this->assertEquals(5000, $tier->daily_request_limit);
        $this->assertEquals(3, $tier->max_keys);
        $this->assertFalse($tier->can_export);
        $this->assertFalse($tier->can_bulk_operations);
    }

    #[Test]
    public function tier_factory_pro_state_returns_correct_attributes(): void
    {
        $tier = Tier::factory()->pro()->make();

        $this->assertEquals('pro', $tier->slug);
        $this->assertEquals(300, $tier->rate_limit_per_minute);
        $this->assertEquals(50000, $tier->daily_request_limit);
        $this->assertEquals(10, $tier->max_keys);
        $this->assertTrue($tier->can_export);
        $this->assertFalse($tier->can_bulk_operations);
    }

    #[Test]
    public function tier_factory_enterprise_state_returns_correct_attributes(): void
    {
        $tier = Tier::factory()->enterprise()->make();

        $this->assertEquals('enterprise', $tier->slug);
        $this->assertEquals(1200, $tier->rate_limit_per_minute);
        $this->assertEquals(500000, $tier->daily_request_limit);
        $this->assertEquals(50, $tier->max_keys);
        $this->assertTrue($tier->can_export);
        $this->assertTrue($tier->can_bulk_operations);
    }

    #[Test]
    public function tier_factory_developer_state_returns_correct_attributes(): void
    {
        $tier = Tier::factory()->developer()->make();

        $this->assertEquals('developer', $tier->slug);
        $this->assertEquals(2400, $tier->rate_limit_per_minute);
        $this->assertEquals(1000000, $tier->daily_request_limit);
        $this->assertEquals(100, $tier->max_keys);
        $this->assertTrue($tier->can_export);
        $this->assertTrue($tier->can_bulk_operations);
    }
}

