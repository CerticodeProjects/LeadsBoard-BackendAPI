<?php

namespace App\Http\Controllers;

use App\Exceptions\TierInUseException;
use App\Models\ApiScope;
use App\Models\Tier;
use App\Services\TierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Controller for the Web-based Admin Tier Management Workbench.
 *
 * Provides GUI access for creating, editing, and inspecting tiers,
 * quotas, permissions, and active subscribers.
 */
class DashboardTierController extends Controller
{
    public function __construct(
        private TierService $tierService
    ) {}

    /**
     * Display a listing of all tiers with quotas, scopes, and counts.
     */
    public function index(): View
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, Tier> $tiers */
        $tiers = Tier::with(['scopes', 'fieldRestrictions'])
            ->withCount(['subscriptions', 'apiKeys'])
            ->orderBy('rate_limit_per_minute', 'asc')
            ->get();

        $scopes = ApiScope::where('name', '!=', '*')->orderBy('name')->get();
        $scopesByResource = $scopes->groupBy('resource');

        $totalTiers = $tiers->count();
        $totalSubscriptions = $tiers->sum('subscriptions_count');
        $totalApiKeys = $tiers->sum('api_keys_count');

        return view('dashboard.tiers.index', compact(
            'tiers',
            'scopes',
            'scopesByResource',
            'totalTiers',
            'totalSubscriptions',
            'totalApiKeys'
        ));
    }

    /**
     * Store a newly created tier in storage.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'slug' => ['required', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_-]*$/', 'unique:tiers,slug'],
            'name' => ['required', 'string', 'max:100'],
            'rate_limit_per_minute' => ['required', 'integer', 'min:0'],
            'daily_request_limit' => ['required', 'integer', 'min:0'],
            'max_keys' => ['required', 'integer', 'min:1'],
            'can_export' => ['nullable'],
            'can_bulk_operations' => ['nullable'],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string', 'exists:api_scopes,name'],
            'field_restrictions' => ['nullable', 'array'],
        ]);

        $validated['can_export'] = $request->boolean('can_export');
        $validated['can_bulk_operations'] = $request->boolean('can_bulk_operations');

        $tier = $this->tierService->createTier($validated);

        return redirect()->route('dashboard.tiers.index')
            ->with('success', "Tier '{$tier->name}' created successfully.");
    }

    /**
     * Update the specified tier in storage.
     */
    public function update(Request $request, Tier $tier): RedirectResponse
    {
        $validated = $request->validate([
            'slug' => ['sometimes', 'string', 'max:32', 'regex:/^[a-z][a-z0-9_-]*$/', Rule::unique('tiers', 'slug')->ignore($tier->id)],
            'name' => ['required', 'string', 'max:100'],
            'rate_limit_per_minute' => ['required', 'integer', 'min:0'],
            'daily_request_limit' => ['required', 'integer', 'min:0'],
            'max_keys' => ['required', 'integer', 'min:1'],
            'can_export' => ['nullable'],
            'can_bulk_operations' => ['nullable'],
            'scopes' => ['nullable', 'array'],
            'scopes.*' => ['string', 'exists:api_scopes,name'],
            'field_restrictions' => ['nullable', 'array'],
        ]);

        $validated['can_export'] = $request->boolean('can_export');
        $validated['can_bulk_operations'] = $request->boolean('can_bulk_operations');

        $updated = $this->tierService->updateTier($tier, $validated);

        return redirect()->route('dashboard.tiers.index')
            ->with('success', "Tier '{$updated->name}' updated successfully.");
    }

    /**
     * Remove the specified tier from storage.
     */
    public function destroy(Tier $tier): RedirectResponse
    {
        $name = $tier->name;

        try {
            $this->tierService->deleteTier($tier);

            return redirect()->route('dashboard.tiers.index')
                ->with('success', "Tier '{$name}' deleted successfully.");
        } catch (TierInUseException $e) {
            return redirect()->route('dashboard.tiers.index')
                ->with('error', $e->getMessage());
        }
    }
}

