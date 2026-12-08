<?php

namespace App\Services;

use App\Exceptions\TierInUseException;
use App\Models\ApiScope;
use App\Models\Tier;
use App\Models\TierFieldRestriction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;

/**
 * Domain service for Tier lifecycle management.
 *
 * Responsibilities (SRP):
 * - Atomic creation: tier attributes + scope assignment + field restrictions
 * - Atomic update: tier attribute sync + scope re-sync + restriction sync + cache busting
 * - Safe deletion: enforce FK referential integrity at application level
 *
 * Design principles:
 * - YAGNI: Only implements what is explicitly defined and tested.
 * - 3NF compliance: Writes through proper pivot relationships, never denormalizes.
 * - Query hygiene: Eager loads scopes before sync to avoid unnecessary queries.
 * - Atomic writes: All compound DB changes wrapped in DB::transaction().
 */
class TierService
{
    /**
     * Create a new Tier with scopes and optional field restrictions, atomically.
     *
     * @param  array{
     *     slug: string,
     *     name: string,
     *     rate_limit_per_minute: int,
     *     daily_request_limit: int,
     *     max_keys: int,
     *     can_export: bool,
     *     can_bulk_operations: bool,
     *     scopes?: array<string>,
     *     field_restrictions?: array<array{resource: string, field_name: string, restriction_type: string}>,
     * } $data
     *
     * @throws ValidationException
     */
    public function createTier(array $data): Tier
    {
        $this->validateTierData($data, existingTier: null);

        return DB::transaction(function () use ($data): Tier {
            $tier = Tier::create([
                'slug'                  => $data['slug'],
                'name'                  => $data['name'],
                'rate_limit_per_minute' => $data['rate_limit_per_minute'],
                'daily_request_limit'   => $data['daily_request_limit'],
                'max_keys'              => $data['max_keys'],
                'can_export'            => $data['can_export'] ?? false,
                'can_bulk_operations'   => $data['can_bulk_operations'] ?? false,
            ]);

            $this->syncScopes($tier, $data['scopes'] ?? []);
            $this->syncFieldRestrictions($tier, $data['field_restrictions'] ?? []);

            return $tier->load(['scopes', 'fieldRestrictions']);
        });
    }

    /**
     * Update an existing Tier's attributes, scopes, and field restrictions atomically.
     *
     * Only provided keys are updated (partial update support).
     * Cache keys for all API keys on this tier are invalidated immediately.
     *
     * @param  array<string, mixed> $data
     *
     * @throws ValidationException
     */
    public function updateTier(Tier $tier, array $data): Tier
    {
        $this->validateTierData($data, existingTier: $tier);

        return DB::transaction(function () use ($tier, $data): Tier {
            // Update scalar attributes only if provided
            $fillable = array_intersect_key($data, array_flip([
                'name', 'rate_limit_per_minute', 'daily_request_limit',
                'max_keys', 'can_export', 'can_bulk_operations',
            ]));

            if (!empty($fillable)) {
                $tier->update($fillable);
            }

            if (array_key_exists('scopes', $data)) {
                $this->syncScopes($tier, $data['scopes']);
            }

            if (array_key_exists('field_restrictions', $data)) {
                $this->syncFieldRestrictions($tier, $data['field_restrictions']);
            }

            // Invalidate cached API key lookups for all keys under this tier
            // so rate limit changes take effect on the next incoming request.
            $this->invalidateTierApiKeyCache($tier);

            return $tier->fresh(['scopes', 'fieldRestrictions']);
        });
    }

    /**
     * Safely delete a Tier — only if no active subscriptions or API keys depend on it.
     *
     * @throws TierInUseException
     */
    public function deleteTier(Tier $tier): bool
    {
        if ($tier->subscriptions()->exists()) {
            throw new TierInUseException(
                "Tier \"{$tier->name}\" ({$tier->slug}) cannot be deleted: {$tier->subscriptions()->count()} subscription(s) are assigned to it. Reassign users to another tier first."
            );
        }

        if ($tier->apiKeys()->exists()) {
            throw new TierInUseException(
                "Tier \"{$tier->name}\" ({$tier->slug}) cannot be deleted: {$tier->apiKeys()->count()} API key(s) are assigned to it. Delete or reassign those keys first."
            );
        }

        return DB::transaction(function () use ($tier): bool {
            // Pivot rows cascade-delete via FK (tier_scopes.tier_id -> tiers.id ON DELETE CASCADE)
            // tier_field_restrictions.tier_id -> tiers.id ON DELETE CASCADE
            return $tier->delete();
        });
    }

    // ── Private Helpers ─────────────────────────────────────────────────────

    /**
     * Sync the tier_scopes pivot for this tier.
     * Resolves scope names to IDs; ignores unknown scope names (KISS).
     *
     * @param array<string> $scopeNames
     */
    private function syncScopes(Tier $tier, array $scopeNames): void
    {
        if (empty($scopeNames)) {
            $tier->scopes()->sync([]);
            return;
        }

        $scopeIds = ApiScope::whereIn('name', $scopeNames)->pluck('id')->all();
        $tier->scopes()->sync($scopeIds);
    }

    /**
     * Sync tier_field_restrictions for this tier.
     * Deletes all existing and re-inserts the provided set.
     *
     * @param array<array{resource: string, field_name: string, restriction_type?: string}> $restrictions
     */
    private function syncFieldRestrictions(Tier $tier, array $restrictions): void
    {
        // Delete all current restrictions for this tier
        $tier->fieldRestrictions()->delete();

        foreach ($restrictions as $restriction) {
            TierFieldRestriction::create([
                'tier_id'          => $tier->id,
                'resource'         => $restriction['resource'],
                'field_name'       => $restriction['field_name'],
                'restriction_type' => $restriction['restriction_type'] ?? 'mask_null',
            ]);
        }
    }

    /**
     * Invalidate the API key lookup cache for all keys belonging to this tier.
     *
     * AuthenticateApiRequest caches API key lookups for 300s.
     * When a tier's limits change we must bust those caches so changes
     * take effect on the very next request, not 5 minutes later.
     */
    private function invalidateTierApiKeyCache(Tier $tier): void
    {
        $tier->apiKeys()->select('key')->cursor()->each(function ($apiKey): void {
            Cache::forget("api_key:{$apiKey->key}");
        });
    }

    /**
     * Validate tier data for create or update.
     * Uses Laravel's Validator for declarative, maintainable rules.
     *
     * @param array<string, mixed> $data
     * @param Tier|null $existingTier  When updating, used to ignore the current tier's slug in uniqueness check.
     *
     * @throws ValidationException
     */
    private function validateTierData(array $data, ?Tier $existingTier): void
    {
        $rules = [];

        if (array_key_exists('slug', $data)) {
            $slugRule = $existingTier
                ? Rule::unique('tiers', 'slug')->ignore($existingTier->id)
                : Rule::unique('tiers', 'slug');
            $rules['slug'] = ['required', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_-]*$/', $slugRule];
        }

        if (array_key_exists('name', $data)) {
            $rules['name'] = ['required', 'string', 'max:100'];
        }

        if (array_key_exists('rate_limit_per_minute', $data)) {
            $rules['rate_limit_per_minute'] = ['required', 'integer', 'min:0'];
        }

        if (array_key_exists('daily_request_limit', $data)) {
            $rules['daily_request_limit'] = ['required', 'integer', 'min:0'];
        }

        if (array_key_exists('max_keys', $data)) {
            $rules['max_keys'] = ['required', 'integer', 'min:1'];
        }

        if (array_key_exists('can_export', $data)) {
            $rules['can_export'] = ['boolean'];
        }

        if (array_key_exists('can_bulk_operations', $data)) {
            $rules['can_bulk_operations'] = ['boolean'];
        }

        if (array_key_exists('scopes', $data)) {
            $rules['scopes'] = ['array'];
            $rules['scopes.*'] = ['string', 'max:50', Rule::exists('api_scopes', 'name')];
        }

        if (array_key_exists('field_restrictions', $data)) {
            $rules['field_restrictions'] = ['array'];
            $rules['field_restrictions.*.resource'] = ['required', 'string', 'max:30'];
            $rules['field_restrictions.*.field_name'] = ['required', 'string', 'max:50'];
            $rules['field_restrictions.*.restriction_type'] = ['sometimes', 'string', 'max:30'];
        }

        if (empty($rules)) {
            return;
        }

        Validator::make($data, $rules)->validate();
    }
}

