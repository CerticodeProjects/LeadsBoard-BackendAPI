<?php

namespace Tests\Feature;

use App\Enums\ApiKeyType;
use App\Models\ApiKey;
use App\Models\ApiScope;
use App\Models\ApiTrace;
use App\Models\Tier;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Feature tests for the Developer API key management endpoints:
 *   - GET    /api/v1/developer/api-keys
 *   - POST   /api/v1/developer/api-keys
 *   - GET    /api/v1/developer/api-keys/{id}
 *   - PATCH  /api/v1/developer/api-keys/{id}
 *   - DELETE /api/v1/developer/api-keys/{id}
 *   - POST   /api/v1/developer/api-keys/{id}/rotate
 *   - GET    /api/v1/developer/traces
 *   - GET    /api/v1/developer/traces/{traceId}
 */
class DeveloperApiKeyTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private Tier $developerTier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->user = User::where('email', 'admin@leadsboard.local')->firstOrFail();
        $this->developerTier = Tier::where('slug', 'developer')->firstOrFail();
    }

    private function createApiKey(array $attributes = []): ApiKey
    {
        $scopes = $attributes['scopes'] ?? ['leads:read'];
        unset($attributes['scopes']);

        $key = ApiKey::create(array_merge([
            'user_id' => $this->user->id,
            'tier_id' => $this->developerTier->id,
            'name' => 'Test Key',
            'key' => hash('sha256', 'lb_sec_' . fake()->lexify('??????????????????????????????')),
            'plain_text_prefix' => 'lb_sec_',
            'key_type' => ApiKeyType::Secret,
            'is_active' => true,
        ], $attributes));

        if (!empty($scopes)) {
            $scopeIds = ApiScope::whereIn('name', $scopes)->pluck('id')->all();
            $key->scopes()->sync($scopeIds);
        }

        return $key;
    }

    #[Test]
    public function developer_can_list_owned_api_keys(): void
    {
        $otherUser = User::where('email', 'free@leadsboard.local')->firstOrFail();

        // Own key
        $this->createApiKey([
            'name' => 'My Web App Key',
            'key_type' => ApiKeyType::Public,
            'plain_text_prefix' => 'lb_pub_',
            'scopes' => ['leads:read'],
        ]);

        // Other user's key
        $otherKey = ApiKey::create([
            'user_id' => $otherUser->id,
            'tier_id' => Tier::where('slug', 'free')->firstOrFail()->id,
            'name' => 'Other User Key',
            'key' => hash('sha256', 'lb_sec_other1234567890123456789012'),
            'plain_text_prefix' => 'lb_sec_',
            'key_type' => ApiKeyType::Secret,
            'is_active' => true,
        ]);
        $otherKey->scopes()->sync(ApiScope::where('name', 'leads:read')->pluck('id')->all());

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/developer/api-keys');

        $response->assertStatus(200);
        $names = collect($response->json('data'))->pluck('name')->all();
        $this->assertContains('My Web App Key', $names);
        $response->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'name', 'key_type', 'prefix', 'scopes', 'tier', 'is_active', 'created_at']
                ],
                'meta' => ['total', 'max_keys', 'tier']
            ]);
    }

    #[Test]
    public function developer_can_create_public_api_key(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/developer/api-keys', [
                'name' => 'Mobile App Public Key',
                'key_type' => 'public',
                'scopes' => ['leads:read', 'stats:read'],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Mobile App Public Key')
            ->assertJsonPath('data.key_type', 'public');
        $this->assertStringStartsWith('lb_pub_', $response->json('data.prefix'));

        $plainKey = $response->json('plain_text_key');
        $this->assertStringStartsWith('lb_pub_', $plainKey);

        // Ensure key hash is stored, not plaintext
        $this->assertDatabaseMissing('api_keys', ['key' => $plainKey]);
        $this->assertDatabaseHas('api_keys', [
            'name' => 'Mobile App Public Key',
            'key' => hash('sha256', $plainKey),
            'user_id' => $this->user->id,
        ]);
    }

    #[Test]
    public function developer_can_create_secret_api_key_with_full_access(): void
    {
        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson('/api/v1/developer/api-keys', [
                'name' => 'Backend Sync Worker',
                'key_type' => 'secret',
                'scopes' => ['*'],
            ]);

        $response->assertStatus(201)
            ->assertJsonPath('data.name', 'Backend Sync Worker')
            ->assertJsonPath('data.key_type', 'secret');
        $this->assertStringStartsWith('lb_sec_', $response->json('data.prefix'));

        $plainKey = $response->json('plain_text_key');
        $this->assertStringStartsWith('lb_sec_', $plainKey);
    }

    #[Test]
    public function developer_cannot_create_key_with_invalid_scopes(): void
    {
        $freeUser = User::where('email', 'free@leadsboard.local')->firstOrFail();

        $response = $this->actingAs($freeUser, 'sanctum')
            ->postJson('/api/v1/developer/api-keys', [
                'name' => 'Bad Scope Key',
                'key_type' => 'secret',
                'scopes' => ['leads:delete', 'webhooks:post'], // not permitted on free tier
            ]);

        $response->assertStatus(403)
            ->assertJsonPath('error', 'unauthorized');
    }

    #[Test]
    public function developer_can_view_single_owned_api_key(): void
    {
        $key = $this->createApiKey([
            'name' => 'Test Key For View',
            'scopes' => ['leads:read'],
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/developer/api-keys/{$key->id}");

        $response->assertStatus(200)
            ->assertJsonPath('data.id', $key->id)
            ->assertJsonPath('data.name', 'Test Key For View')
            ->assertJsonStructure(['data' => ['allowed_ips', 'usage_count']]);
    }

    #[Test]
    public function developer_cannot_view_another_users_key(): void
    {
        $otherUser = User::where('email', 'free@leadsboard.local')->firstOrFail();
        $freeTier = Tier::where('slug', 'free')->firstOrFail();

        $otherKey = ApiKey::create([
            'user_id' => $otherUser->id,
            'tier_id' => $freeTier->id,
            'name' => 'Private Other Key',
            'key' => hash('sha256', 'lb_sec_private1234567890123456789'),
            'plain_text_prefix' => 'lb_sec_',
            'key_type' => ApiKeyType::Secret,
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/developer/api-keys/{$otherKey->id}");

        $response->assertStatus(404);
    }

    #[Test]
    public function developer_can_update_key_name_and_active_status(): void
    {
        $key = $this->createApiKey([
            'name' => 'Original Name',
            'is_active' => true,
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->patchJson("/api/v1/developer/api-keys/{$key->id}", [
                'name' => 'Renamed Key',
                'is_active' => false,
            ]);

        $response->assertStatus(200)
            ->assertJsonPath('data.name', 'Renamed Key')
            ->assertJsonPath('data.is_active', false);

        $this->assertDatabaseHas('api_keys', [
            'id' => $key->id,
            'name' => 'Renamed Key',
            'is_active' => false,
        ]);
    }

    #[Test]
    public function developer_can_rotate_api_key(): void
    {
        $oldPlainKey = 'lb_sec_initial1234567890123456789012';
        $key = $this->createApiKey([
            'name' => 'Rotate Me',
            'key' => hash('sha256', $oldPlainKey),
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->postJson("/api/v1/developer/api-keys/{$key->id}/rotate");

        $response->assertStatus(200)
            ->assertJsonStructure(['message', 'data', 'plain_text_key', 'warning']);

        $newPlainKey = $response->json('plain_text_key');
        $this->assertNotEquals($oldPlainKey, $newPlainKey);
        $this->assertStringStartsWith('lb_sec_', $newPlainKey);

        // Old key should no longer exist in hash lookup
        $this->assertDatabaseMissing('api_keys', ['key' => hash('sha256', $oldPlainKey)]);
        $this->assertDatabaseHas('api_keys', ['key' => hash('sha256', $newPlainKey)]);
    }

    #[Test]
    public function developer_can_revoke_api_key(): void
    {
        $key = $this->createApiKey([
            'name' => 'To Be Revoked',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->deleteJson("/api/v1/developer/api-keys/{$key->id}");

        $response->assertStatus(200)
            ->assertJsonPath('message', 'API key revoked and deleted successfully.');

        $this->assertDatabaseMissing('api_keys', ['id' => $key->id]);
    }

    #[Test]
    public function developer_can_query_trace_logs_for_owned_keys(): void
    {
        $key = $this->createApiKey(['name' => 'Trace Key']);

        // Create trace for user's key
        ApiTrace::create([
            'trace_id' => fake()->uuid(),
            'api_key_id' => $key->id,
            'user_id' => $this->user->id,
            'method' => 'GET',
            'path' => 'api/v1/leads',
            'status_code' => 200,
            'duration_ms' => 45,
            'ip_address' => '127.0.0.1',
        ]);

        // Create trace for other user
        $otherUser = User::where('email', 'free@leadsboard.local')->firstOrFail();
        ApiTrace::create([
            'trace_id' => fake()->uuid(),
            'user_id' => $otherUser->id,
            'method' => 'GET',
            'path' => 'api/v1/leads',
            'status_code' => 200,
            'duration_ms' => 60,
            'ip_address' => '10.0.0.1',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson('/api/v1/developer/traces');

        $response->assertStatus(200)
            ->assertJsonPath('data.0.ip_address', '127.0.0.1');
    }

    #[Test]
    public function developer_can_query_single_trace_by_uuid(): void
    {
        $traceUuid = fake()->uuid();
        ApiTrace::create([
            'trace_id' => $traceUuid,
            'user_id' => $this->user->id,
            'method' => 'POST',
            'path' => 'api/v1/leads',
            'status_code' => 201,
            'duration_ms' => 85,
            'ip_address' => '127.0.0.1',
        ]);

        $response = $this->actingAs($this->user, 'sanctum')
            ->getJson("/api/v1/developer/traces/{$traceUuid}");

        $response->assertStatus(200)
            ->assertJsonPath('data.trace_id', $traceUuid)
            ->assertJsonPath('data.status_code', 201);
    }
}
