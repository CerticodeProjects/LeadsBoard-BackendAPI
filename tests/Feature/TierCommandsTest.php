<?php

namespace Tests\Feature;

use App\Models\Tier;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for Tier Artisan CLI commands:
 * - tier:list
 * - tier:seed-sample
 */
class TierCommandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    #[Test]
    public function tier_list_command_outputs_formatted_table(): void
    {
        $this->artisan('tier:list')
            ->assertSuccessful()
            ->expectsOutputToContain('Rate/min')
            ->expectsOutputToContain('free')
            ->expectsOutputToContain('pro')
            ->expectsOutputToContain('enterprise')
            ->expectsOutputToContain('developer')
            ->expectsOutputToContain('active subscriptions');
    }

    #[Test]
    public function tier_seed_sample_command_creates_sample_tiers(): void
    {
        $this->artisan('tier:seed-sample')
            ->assertSuccessful()
            ->expectsOutputToContain('Sample tiers seeded successfully');

        // Verify starter tier
        $starter = Tier::where('slug', 'starter')->first();
        $this->assertNotNull($starter);
        $this->assertEquals(150, $starter->rate_limit_per_minute);
        $this->assertEquals(20000, $starter->daily_request_limit);
        $this->assertEquals(5, $starter->max_keys);
        $this->assertTrue((bool) $starter->can_export);
        $this->assertFalse((bool) $starter->can_bulk_operations);
        $this->assertTrue($starter->hasScope('leads:read'));
        $this->assertTrue($starter->hasScope('leads:write'));

        // Verify agency tier
        $agency = Tier::where('slug', 'agency')->first();
        $this->assertNotNull($agency);
        $this->assertEquals(600, $agency->rate_limit_per_minute);
        $this->assertEquals(100000, $agency->daily_request_limit);
        $this->assertEquals(20, $agency->max_keys);
        $this->assertTrue((bool) $agency->can_export);
        $this->assertTrue((bool) $agency->can_bulk_operations);
        $this->assertTrue($agency->hasScope('leads:delete'));
        $this->assertTrue($agency->hasScope('leads:export'));

        // Verify trial tier with field restriction
        $trial = Tier::where('slug', 'trial')->first();
        $this->assertNotNull($trial);
        $this->assertEquals(30, $trial->rate_limit_per_minute);
        $this->assertEquals(1000, $trial->daily_request_limit);
        $this->assertEquals(1, $trial->max_keys);
        $this->assertTrue($trial->isFieldRestricted('leads', 'contact_number'));

        // Verify idempotency (re-running should succeed without duplicate errors)
        $this->artisan('tier:seed-sample')
            ->assertSuccessful();
    }
}