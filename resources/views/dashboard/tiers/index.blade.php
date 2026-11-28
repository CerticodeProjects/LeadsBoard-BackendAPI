<x-layout title="Tier Levels — LeadsBoard">
    <div class="page-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;">
        <div>
            <h1>Tier Levels</h1>
            <p style="color: var(--on-surface-variant); font-size: 13px; margin-top: 4px;">
                Configure API tiers, request rate ceilings, daily quotas, allowed scopes, and field masking policies.
            </p>
        </div>
        <button type="button" class="btn btn-primary" onclick="openCreateModal()">
            + Create Tier
        </button>
    </div>

    @if($errors->any())
        <div class="alert alert-error" style="margin-bottom: 20px;">
            <strong>Validation Errors:</strong>
            <ul style="margin-left: 20px; font-size: 13px; margin-top: 4px;">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(session('success'))
        <div class="alert alert-success" style="margin-bottom: 20px;">
            {{ session('success') }}
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-error" style="margin-bottom: 20px;">
            {{ session('error') }}
        </div>
    @endif

    {{-- Stat Cards --}}
    <div class="stat-cards" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 16px; margin-bottom: 24px;">
        <div class="stat-card" style="background: var(--surface-low); border: 1px solid var(--outline); padding: 16px; border-radius: 8px;">
            <div style="font-size: 12px; font-weight: 600; text-transform: uppercase; color: var(--on-surface-variant); margin-bottom: 6px;">Total Tiers</div>
            <div style="font-size: 28px; font-weight: 700; color: var(--primary);">{{ $totalTiers }}</div>
            <div style="font-size: 12px; color: var(--on-surface-variant); margin-top: 4px;">Configured API Plans</div>
        </div>
        <div class="stat-card" style="background: var(--surface-low); border: 1px solid var(--outline); padding: 16px; border-radius: 8px;">
            <div style="font-size: 12px; font-weight: 600; text-transform: uppercase; color: var(--on-surface-variant); margin-bottom: 6px;">Active Subscriptions</div>
            <div style="font-size: 28px; font-weight: 700; color: var(--secondary);">{{ $totalSubscriptions }}</div>
            <div style="font-size: 12px; color: var(--on-surface-variant); margin-top: 4px;">User Accounts Assigned</div>
        </div>
        <div class="stat-card" style="background: var(--surface-low); border: 1px solid var(--outline); padding: 16px; border-radius: 8px;">
            <div style="font-size: 12px; font-weight: 600; text-transform: uppercase; color: var(--on-surface-variant); margin-bottom: 6px;">Governed API Keys</div>
            <div style="font-size: 28px; font-weight: 700; color: var(--tertiary);">{{ $totalApiKeys }}</div>
            <div style="font-size: 12px; color: var(--on-surface-variant); margin-top: 4px;">Active Keys Bound</div>
        </div>
    </div>

    {{-- Tier Listing Table --}}
    <div class="table-container">
        <table>
            <thead>
                <tr>
                    <th>Slug</th>
                    <th>Name</th>
                    <th>Rate / Min</th>
                    <th>Daily Quota</th>
                    <th>Max Keys</th>
                    <th>Capabilities</th>
                    <th style="min-width: 160px;">Scopes</th>
                    <th>Subscribers</th>
                    <th>API Keys</th>
                    <th style="text-align: right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                @forelse($tiers as $tier)
                    @php
                        $tierScopes = $tier->scopes->pluck('name')->all();
                        $tierPayload = [
                            'id' => $tier->id,
                            'slug' => $tier->slug,
                            'name' => $tier->name,
                            'rate_limit_per_minute' => $tier->rate_limit_per_minute,
                            'daily_request_limit' => $tier->daily_request_limit,
                            'max_keys' => $tier->max_keys,
                            'can_export' => (bool)$tier->can_export,
                            'can_bulk_operations' => (bool)$tier->can_bulk_operations,
                            'scopes' => $tierScopes,
                        ];
                    @endphp
                    <tr>
                        <td>
                            <code style="background: var(--surface); padding: 3px 8px; border-radius: 4px; font-weight: 600; font-size: 13px; color: var(--primary);">
                                {{ $tier->slug }}
                            </code>
                        </td>
                        <td>
                            <strong>{{ $tier->name }}</strong>
                        </td>
                        <td>
                            <span style="font-weight: 600;">{{ number_format($tier->rate_limit_per_minute) }}</span>
                            <span style="color: var(--on-surface-variant); font-size: 12px;">/m</span>
                        </td>
                        <td>
                            <span style="font-weight: 600;">{{ number_format($tier->daily_request_limit) }}</span>
                            <span style="color: var(--on-surface-variant); font-size: 12px;">/day</span>
                        </td>
                        <td>
                            <span class="chip" style="background: var(--surface); font-weight: 600;">
                                {{ $tier->max_keys }} key{{ $tier->max_keys > 1 ? 's' : '' }}
                            </span>
                        </td>
                        <td>
                            <div style="display: flex; gap: 4px; flex-wrap: wrap;">
                                @if($tier->can_export)
                                    <span class="chip" style="background: rgba(31, 169, 125, 0.12); color: #106647; font-size: 11px; padding: 2px 6px;">Export</span>
                                @endif
                                @if($tier->can_bulk_operations)
                                    <span class="chip" style="background: rgba(62, 147, 184, 0.12); color: #006064; font-size: 11px; padding: 2px 6px;">Bulk Ops</span>
                                @endif
                                @if(!$tier->can_export && !$tier->can_bulk_operations)
                                    <span style="font-size: 12px; color: var(--on-surface-variant);">Standard</span>
                                @endif
                            </div>
                        </td>
                        <td style="white-space: normal; max-width: 200px;">
                            <div style="display: flex; flex-wrap: wrap; gap: 4px;">
                                @if(in_array('*', $tierScopes))
                                    <span class="chip" style="background: var(--primary-container); color: var(--on-primary-container); font-weight: 600; font-size: 11px;">Full Access (*)</span>
                                @else
                                    @foreach(array_slice($tierScopes, 0, 3) as $s)
                                        <span class="chip" style="font-size: 10px; padding: 2px 6px; background: var(--surface); border: 1px solid var(--outline); color: var(--on-surface-variant);">{{ $s }}</span>
                                    @endforeach
                                    @if(count($tierScopes) > 3)
                                        <span class="chip" title="{{ implode(', ', $tierScopes) }}" style="font-size: 10px; padding: 2px 6px; background: var(--surface-container); color: var(--on-surface-variant); cursor: help;">
                                            +{{ count($tierScopes) - 3 }} more
                                        </span>
                                    @endif
                                @endif
                            </div>
                        </td>
                        <td>
                            <span style="font-weight: 600; color: var(--on-surface);">{{ $tier->subscriptions_count }}</span>
                            <span style="font-size: 12px; color: var(--on-surface-variant);">users</span>
                        </td>
                        <td>
                            <span style="font-weight: 600; color: var(--on-surface);">{{ $tier->api_keys_count }}</span>
                            <span style="font-size: 12px; color: var(--on-surface-variant);">keys</span>
                        </td>
                        <td style="text-align: right; white-space: nowrap;">
                            <div style="display: inline-flex; gap: 6px;">
                                <button type="button" class="btn btn-outline" style="padding: 5px 10px; font-size: 12px;" onclick='openEditModal(@json($tierPayload))'>
                                    Edit
                                </button>
                                <form method="POST" action="{{ route('dashboard.tiers.destroy', $tier->id) }}" onsubmit="return confirm('Are you sure you want to delete tier \'{{ $tier->name }}\'? This cannot be undone.');" style="display: inline;">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn" style="padding: 5px 10px; font-size: 12px; background: var(--error-container); color: var(--on-error-container); border: 1px solid #f5c6cb;">
                                        Delete
                                    </button>
                                </form>
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="10" class="empty-state">
                            <p>No tiers configured yet.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- Create Modal --}}
    <dialog id="createTierModal" onclick="if(event.target === this) this.close()" style="padding: 24px; border: 1px solid var(--outline); border-radius: 12px; margin: auto; max-width: 680px; width: 95%; max-height: 90vh; overflow-y: auto; box-shadow: 0 4px 20px var(--shadow-strong); background: var(--surface-low); color: var(--on-background);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <h2 style="margin: 0; font-size: 18px;">Create New API Tier</h2>
            <button type="button" onclick="document.getElementById('createTierModal').close()" style="background:none; border:none; font-size:20px; cursor:pointer; color: var(--on-surface-variant);">&times;</button>
        </div>

        <form method="POST" action="{{ route('dashboard.tiers.store') }}">
            @csrf

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Slug (Unique Identifier)</label>
                    <input type="text" name="slug" required placeholder="e.g. starter, growth, trial" style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--background); color: var(--on-background); font-size: 13px;">
                </div>
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Tier Name</label>
                    <input type="text" name="name" required placeholder="e.g. Starter Plan" style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--background); color: var(--on-background); font-size: 13px;">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; margin-bottom: 16px;">
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Rate Limit (req/min)</label>
                    <input type="number" name="rate_limit_per_minute" required min="0" value="120" style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--background); color: var(--on-background); font-size: 13px;">
                </div>
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Daily Quota</label>
                    <input type="number" name="daily_request_limit" required min="0" value="15000" style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--background); color: var(--on-background); font-size: 13px;">
                </div>
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Max API Keys</label>
                    <input type="number" name="max_keys" required min="1" value="5" style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--background); color: var(--on-background); font-size: 13px;">
                </div>
            </div>

            <div style="display: flex; gap: 24px; margin-bottom: 16px; background: var(--surface); padding: 12px 16px; border-radius: 6px; border: 1px solid var(--outline);">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    <input type="checkbox" name="can_export" value="1">
                    <span>Allow CSV Export</span>
                </label>
                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    <input type="checkbox" name="can_bulk_operations" value="1">
                    <span>Allow Bulk Operations</span>
                </label>
            </div>

            {{-- Scopes Matrix --}}
            <div style="background: var(--surface); border: 1px solid var(--outline); border-radius: 8px; padding: 14px; margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <label style="font-weight: 600; font-size: 12px; text-transform: uppercase; color: var(--on-surface);">
                        Permitted Scopes
                    </label>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" class="btn btn-outline" style="padding: 2px 8px; font-size: 11px;" onclick="selectAllScopes('create', true)">Select All</button>
                        <button type="button" class="btn btn-outline" style="padding: 2px 8px; font-size: 11px;" onclick="selectAllScopes('create', false)">Clear</button>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px;">
                    @foreach($scopesByResource as $resource => $resourceScopes)
                        <div style="background: var(--background); border: 1px solid var(--outline); border-radius: 6px; padding: 10px;">
                            <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--primary); margin-bottom: 8px;">
                                {{ $resource }}
                            </div>
                            <div style="display: flex; flex-direction: column; gap: 6px;">
                                @foreach($resourceScopes as $s)
                                    <label style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--on-surface); cursor: pointer;">
                                        <input type="checkbox" name="scopes[]" value="{{ $s->name }}" class="create-tier-scope">
                                        {{ $s->action }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 12px; border-top: 1px solid var(--outline); padding-top: 16px;">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('createTierModal').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Create Tier</button>
            </div>
        </form>
    </dialog>

    {{-- Edit Modal --}}
    <dialog id="editTierModal" onclick="if(event.target === this) this.close()" style="padding: 24px; border: 1px solid var(--outline); border-radius: 12px; margin: auto; max-width: 680px; width: 95%; max-height: 90vh; overflow-y: auto; box-shadow: 0 4px 20px var(--shadow-strong); background: var(--surface-low); color: var(--on-background);">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px;">
            <div style="display: flex; align-items: center; gap: 10px;">
                <h2 style="margin: 0; font-size: 18px;">Edit Tier: <span id="editTierTitle"></span></h2>
                <code id="editTierSlugBadge" style="background: var(--surface); padding: 2px 6px; border-radius: 4px; font-size: 12px;"></code>
            </div>
            <button type="button" onclick="document.getElementById('editTierModal').close()" style="background:none; border:none; font-size:20px; cursor:pointer; color: var(--on-surface-variant);">&times;</button>
        </div>

        <form id="editTierForm" method="POST">
            @csrf
            @method('PUT')

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 16px;">
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Slug</label>
                    <input type="text" id="editSlug" name="slug" readonly style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--surface); color: var(--on-surface-variant); font-size: 13px;">
                </div>
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Tier Name</label>
                    <input type="text" id="editName" name="name" required style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--background); color: var(--on-background); font-size: 13px;">
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 12px; margin-bottom: 16px;">
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Rate Limit (req/min)</label>
                    <input type="number" id="editRateLimit" name="rate_limit_per_minute" required min="0" style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--background); color: var(--on-background); font-size: 13px;">
                </div>
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Daily Quota</label>
                    <input type="number" id="editDailyLimit" name="daily_request_limit" required min="0" style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--background); color: var(--on-background); font-size: 13px;">
                </div>
                <div>
                    <label style="display:block; font-weight: 600; font-size: 12px; margin-bottom: 6px; text-transform: uppercase; color: var(--on-surface-variant);">Max API Keys</label>
                    <input type="number" id="editMaxKeys" name="max_keys" required min="1" style="width: 100%; padding: 9px 12px; border: 1px solid var(--outline); border-radius: 6px; background: var(--background); color: var(--on-background); font-size: 13px;">
                </div>
            </div>

            <div style="display: flex; gap: 24px; margin-bottom: 16px; background: var(--surface); padding: 12px 16px; border-radius: 6px; border: 1px solid var(--outline);">
                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    <input type="checkbox" id="editCanExport" name="can_export" value="1">
                    <span>Allow CSV Export</span>
                </label>
                <label style="display: flex; align-items: center; gap: 8px; font-size: 13px; font-weight: 600; cursor: pointer;">
                    <input type="checkbox" id="editCanBulk" name="can_bulk_operations" value="1">
                    <span>Allow Bulk Operations</span>
                </label>
            </div>

            {{-- Scopes Matrix --}}
            <div style="background: var(--surface); border: 1px solid var(--outline); border-radius: 8px; padding: 14px; margin-bottom: 20px;">
                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
                    <label style="font-weight: 600; font-size: 12px; text-transform: uppercase; color: var(--on-surface);">
                        Permitted Scopes
                    </label>
                    <div style="display: flex; gap: 8px;">
                        <button type="button" class="btn btn-outline" style="padding: 2px 8px; font-size: 11px;" onclick="selectAllScopes('edit', true)">Select All</button>
                        <button type="button" class="btn btn-outline" style="padding: 2px 8px; font-size: 11px;" onclick="selectAllScopes('edit', false)">Clear</button>
                    </div>
                </div>

                <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px;">
                    @foreach($scopesByResource as $resource => $resourceScopes)
                        <div style="background: var(--background); border: 1px solid var(--outline); border-radius: 6px; padding: 10px;">
                            <div style="font-size: 11px; font-weight: 700; text-transform: uppercase; color: var(--primary); margin-bottom: 8px;">
                                {{ $resource }}
                            </div>
                            <div style="display: flex; flex-direction: column; gap: 6px;">
                                @foreach($resourceScopes as $s)
                                    <label style="display: flex; align-items: center; gap: 6px; font-size: 12px; color: var(--on-surface); cursor: pointer;">
                                        <input type="checkbox" name="scopes[]" value="{{ $s->name }}" class="edit-tier-scope" data-scope="{{ $s->name }}">
                                        {{ $s->action }}
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <div style="display: flex; justify-content: flex-end; gap: 12px; border-top: 1px solid var(--outline); padding-top: 16px;">
                <button type="button" class="btn btn-outline" onclick="document.getElementById('editTierModal').close()">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Changes</button>
            </div>
        </form>
    </dialog>

    @push('scripts')
    <script>
        function openCreateModal() {
            document.getElementById('createTierModal').showModal();
        }

        function openEditModal(tier) {
            document.getElementById('editTierTitle').textContent = tier.name;
            document.getElementById('editTierSlugBadge').textContent = tier.slug;
            document.getElementById('editSlug').value = tier.slug;
            document.getElementById('editName').value = tier.name;
            document.getElementById('editRateLimit').value = tier.rate_limit_per_minute;
            document.getElementById('editDailyLimit').value = tier.daily_request_limit;
            document.getElementById('editMaxKeys').value = tier.max_keys;
            document.getElementById('editCanExport').checked = !!tier.can_export;
            document.getElementById('editCanBulk').checked = !!tier.can_bulk_operations;

            // Form action
            document.getElementById('editTierForm').action = '/dashboard/tiers/' + tier.id;

            // Check scopes
            const scopes = tier.scopes || [];
            document.querySelectorAll('.edit-tier-scope').forEach(cb => {
                cb.checked = scopes.includes(cb.dataset.scope);
            });

            document.getElementById('editTierModal').showModal();
        }

        function selectAllScopes(mode, check) {
            const selector = mode === 'create' ? '.create-tier-scope' : '.edit-tier-scope';
            document.querySelectorAll(selector).forEach(cb => {
                cb.checked = check;
            });
        }
    </script>
    @endpush
</x-layout>

