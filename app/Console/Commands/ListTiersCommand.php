<?php

namespace App\Console\Commands;

use App\Models\Tier;
use Illuminate\Console\Command;

/**
 * Display a formatted terminal summary table of all configured API tiers.
 */
class ListTiersCommand extends Command
{
    protected $signature = 'tier:list';

    protected $description = 'Display all configured API tiers with quotas, capabilities, and usage counts';

    public function handle(): int
    {
        $tiers = Tier::with(['scopes', 'fieldRestrictions'])
            ->withCount(['subscriptions', 'apiKeys'])
            ->orderBy('rate_limit_per_minute', 'asc')
            ->get();

        if ($tiers->isEmpty()) {
            $this->warn('No tiers configured in database.');
            return self::SUCCESS;
        }

        $headers = [
            'ID',
            'Slug',
            'Name',
            'Rate/min',
            'Daily Limit',
            'Max Keys',
            'Export',
            'Bulk',
            'Scopes',
            'Users',
            'Keys',
        ];

        $rows = $tiers->map(function (Tier $tier) {
            $scopes = $tier->scopes->pluck('name')->all();
            $scopeSummary = in_array('*', $scopes)
                ? 'Full Access (*)'
                : (count($scopes) > 0 ? count($scopes) . ' scopes' : 'None');

            return [
                $tier->id,
                $tier->slug,
                $tier->name,
                number_format($tier->rate_limit_per_minute) . '/m',
                number_format($tier->daily_request_limit) . '/day',
                $tier->max_keys,
                $tier->can_export ? 'Yes' : 'No',
                $tier->can_bulk_operations ? 'Yes' : 'No',
                $scopeSummary,
                $tier->subscriptions_count,
                $tier->api_keys_count,
            ];
        })->all();

        $this->table($headers, $rows);

        $this->info("Total: {$tiers->count()} tiers | {$tiers->sum('subscriptions_count')} active subscriptions | {$tiers->sum('api_keys_count')} API keys governed.");

        return self::SUCCESS;
    }
}

