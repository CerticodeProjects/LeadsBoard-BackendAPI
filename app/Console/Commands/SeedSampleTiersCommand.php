<?php

namespace App\Console\Commands;

use App\Models\Tier;
use App\Services\TierService;
use Illuminate\Console\Command;

/**
 * Seed or update ready-to-use sample tiers (starter, agency, trial)
 * with customized quotas, capabilities, scopes, and field restrictions.
 */
class SeedSampleTiersCommand extends Command
{
    protected $signature = 'tier:seed-sample {--force : Overwrite existing sample tiers}';

    protected $description = 'Seed ready-to-use sample tiers (starter, agency, trial) with customized quotas and scopes';

    public function __construct(
        private TierService $tierService
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        $samples = [
            [
                'slug' => 'starter',
                'name' => 'Starter Growth Plan',
                'rate_limit_per_minute' => 150,
                'daily_request_limit' => 20000,
                'max_keys' => 5,
                'can_export' => true,
                'can_bulk_operations' => false,
                'scopes' => ['leads:read', 'leads:write', 'tags:read', 'stats:read'],
            ],
            [
                'slug' => 'agency',
                'name' => 'Agency Scale Plan',
                'rate_limit_per_minute' => 600,
                'daily_request_limit' => 100000,
                'max_keys' => 20,
                'can_export' => true,
                'can_bulk_operations' => true,
                'scopes' => ['leads:read', 'leads:write', 'leads:delete', 'leads:export', 'tags:read', 'tags:write', 'stats:read'],
            ],
            [
                'slug' => 'trial',
                'name' => 'Free Trial Sandbox',
                'rate_limit_per_minute' => 30,
                'daily_request_limit' => 1000,
                'max_keys' => 1,
                'can_export' => false,
                'can_bulk_operations' => false,
                'scopes' => ['leads:read', 'tags:read', 'stats:read'],
                'field_restrictions' => [
                    [
                        'resource' => 'leads',
                        'field_name' => 'contact_number',
                        'restriction_type' => 'mask_null',
                    ],
                ],
            ],
        ];

        foreach ($samples as $sampleData) {
            $existing = Tier::where('slug', $sampleData['slug'])->first();

            if ($existing) {
                $this->tierService->updateTier($existing, $sampleData);
                $this->line("  - Updated sample tier: <info>{$sampleData['slug']}</info> ({$sampleData['name']})");
            } else {
                $this->tierService->createTier($sampleData);
                $this->line("  - Created sample tier: <info>{$sampleData['slug']}</info> ({$sampleData['name']})");
            }
        }

        $this->info('Sample tiers seeded successfully: starter, agency, trial.');

        return self::SUCCESS;
    }
}

