<?php

namespace Database\Factories;

use App\Models\Tier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Factory for Tier model.
 *
 * Provides deterministic states for the 4 canonical tiers and
 * a randomized default state for quick custom tier generation in tests.
 *
 * Usage:
 *   Tier::factory()->create()              // random custom tier
 *   Tier::factory()->free()->make()        // Free Client specs
 *   Tier::factory()->pro()->make()         // Pro / Growth specs
 *   Tier::factory()->enterprise()->make()  // Enterprise specs
 *   Tier::factory()->developer()->make()   // Developer / Internal specs
 *
 * @extends Factory<Tier>
 */
class TierFactory extends Factory
{
    protected $model = Tier::class;

    /**
     * Default state: a randomized valid custom tier for general test scaffolding.
     */
    public function definition(): array
    {
        return [
            'slug'                  => $this->faker->unique()->lexify('tier_????'),
            'name'                  => $this->faker->words(2, true) . ' Plan',
            'rate_limit_per_minute' => $this->faker->randomElement([60, 120, 150, 300, 600]),
            'daily_request_limit'   => $this->faker->randomElement([5000, 10000, 20000, 50000]),
            'max_keys'              => $this->faker->numberBetween(1, 20),
            'can_export'            => $this->faker->boolean(),
            'can_bulk_operations'   => false,
        ];
    }

    // ── Canonical Tier States ────────────────────────────────────────

    /**
     * Free Client tier specs (matches TierAndScopeSeeder exactly).
     */
    public function free(): static
    {
        return $this->state([
            'slug'                  => 'free',
            'name'                  => 'Free Client',
            'rate_limit_per_minute' => 60,
            'daily_request_limit'   => 5000,
            'max_keys'              => 3,
            'can_export'            => false,
            'can_bulk_operations'   => false,
        ]);
    }

    /**
     * Pro / Growth tier specs.
     */
    public function pro(): static
    {
        return $this->state([
            'slug'                  => 'pro',
            'name'                  => 'Pro / Growth',
            'rate_limit_per_minute' => 300,
            'daily_request_limit'   => 50000,
            'max_keys'              => 10,
            'can_export'            => true,
            'can_bulk_operations'   => false,
        ]);
    }

    /**
     * Enterprise tier specs.
     */
    public function enterprise(): static
    {
        return $this->state([
            'slug'                  => 'enterprise',
            'name'                  => 'Enterprise',
            'rate_limit_per_minute' => 1200,
            'daily_request_limit'   => 500000,
            'max_keys'              => 50,
            'can_export'            => true,
            'can_bulk_operations'   => true,
        ]);
    }

    /**
     * Developer / Internal tier specs.
     */
    public function developer(): static
    {
        return $this->state([
            'slug'                  => 'developer',
            'name'                  => 'Developer / Internal',
            'rate_limit_per_minute' => 2400,
            'daily_request_limit'   => 1000000,
            'max_keys'              => 100,
            'can_export'            => true,
            'can_bulk_operations'   => true,
        ]);
    }
}

