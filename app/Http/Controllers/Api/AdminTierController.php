<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\TierInUseException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreTierRequest;
use App\Http\Requests\UpdateTierRequest;
use App\Models\Tier;
use App\Services\TierService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin REST API for managing Tier API Levels.
 *
 * Gated strictly to administrative users.
 * Supports complete lifecycle: listing, inspecting, creating, updating, and safe deletion.
 */
class AdminTierController extends Controller
{
    public function __construct(
        private TierService $tierService
    ) {}

    /**
     * Check that the authenticated user has admin privileges.
     */
    private function authorizeAdmin(Request $request): ?JsonResponse
    {
        $user = $request->user();
        if (!$user || !$user->isAdmin()) {
            return response()->json([
                'error' => 'forbidden',
                'message' => 'Admin privileges required.',
            ], 403);
        }

        return null;
    }

    /**
     * List all tiers with scopes, quotas, and subscription/API key counts.
     */
    public function index(Request $request): JsonResponse
    {
        if ($authError = $this->authorizeAdmin($request)) {
            return $authError;
        }

        /** @var \Illuminate\Database\Eloquent\Collection<int, Tier> $tiers */
        $tiers = Tier::with(['scopes', 'fieldRestrictions'])
            ->withCount(['subscriptions', 'apiKeys'])
            ->orderBy('rate_limit_per_minute')
            ->get();

        return response()->json([
            'data' => $tiers->map(fn (Tier $tier) => $this->formatTier($tier)),
            'meta' => [
                'total' => $tiers->count(),
            ],
        ]);
    }

    /**
     * Retrieve a single tier by ID or slug.
     */
    public function show(Request $request, Tier $tier): JsonResponse
    {
        if ($authError = $this->authorizeAdmin($request)) {
            return $authError;
        }

        $tier->loadMissing(['scopes', 'fieldRestrictions'])->loadCount(['subscriptions', 'apiKeys']);

        return response()->json([
            'data' => $this->formatTier($tier, detailed: true),
        ]);
    }

    /**
     * Create a new tier atomically with scopes and field restrictions.
     */
    public function store(StoreTierRequest $request): JsonResponse
    {
        if ($authError = $this->authorizeAdmin($request)) {
            return $authError;
        }

        $tier = $this->tierService->createTier($request->validated());
        $tier->load(['scopes', 'fieldRestrictions'])->loadCount(['subscriptions', 'apiKeys']);

        return response()->json([
            'data' => $this->formatTier($tier, detailed: true),
        ], 201);
    }

    /**
     * Update an existing tier's attributes, quotas, scopes, and restrictions.
     */
    public function update(UpdateTierRequest $request, Tier $tier): JsonResponse
    {
        if ($authError = $this->authorizeAdmin($request)) {
            return $authError;
        }

        $tier = $this->tierService->updateTier($tier, $request->validated());
        $tier->load(['scopes', 'fieldRestrictions'])->loadCount(['subscriptions', 'apiKeys']);

        return response()->json([
            'data' => $this->formatTier($tier, detailed: true),
        ]);
    }

    /**
     * Safely delete a tier if not referenced by active subscriptions or API keys.
     */
    public function destroy(Request $request, Tier $tier): JsonResponse
    {
        if ($authError = $this->authorizeAdmin($request)) {
            return $authError;
        }

        try {
            $this->tierService->deleteTier($tier);

            return response()->json([
                'success' => true,
                'message' => "Tier '{$tier->slug}' deleted successfully.",
            ]);
        } catch (TierInUseException $e) {
            return response()->json([
                'error' => 'tier_in_use',
                'message' => $e->getMessage(),
            ], 409);
        }
    }

    /**
     * Format a Tier model into standard API JSON response array.
     */
    private function formatTier(Tier $tier, bool $detailed = false): array
    {
        $payload = [
            'id' => $tier->id,
            'slug' => $tier->slug,
            'name' => $tier->name,
            'rate_limit_per_minute' => $tier->rate_limit_per_minute,
            'daily_request_limit' => $tier->daily_request_limit,
            'max_keys' => $tier->max_keys,
            'can_export' => (bool) $tier->can_export,
            'can_bulk_operations' => (bool) $tier->can_bulk_operations,
            'scopes' => $tier->scopes->pluck('name')->values()->all(),
            'subscriptions_count' => $tier->subscriptions_count ?? 0,
            'api_keys_count' => $tier->api_keys_count ?? 0,
            'created_at' => $tier->created_at?->toISOString(),
            'updated_at' => $tier->updated_at?->toISOString(),
        ];

        if ($detailed || $tier->relationLoaded('fieldRestrictions')) {
            $payload['field_restrictions'] = $tier->fieldRestrictions->map(fn ($r) => [
                'resource' => $r->resource,
                'field_name' => $r->field_name,
                'restriction_type' => $r->restriction_type,
            ])->values()->all();
        }

        return $payload;
    }
}
