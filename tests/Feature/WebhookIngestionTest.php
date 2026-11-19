<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Services\LeadIngestionService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WebhookIngestionTest extends TestCase
{
    use RefreshDatabase;

    private string $apiKey = 'lb_sec_n8n_test_automation_key';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
    }

    public function test_rejects_webhook_request_without_token(): void
    {
        $payload = [
            'Full Name' => 'Frank Mortensen',
            'Job Title' => 'Deputy CEO',
            'Title Tier' => 'C-Level',
            'Corporate Work Email' => 'frank@example.com',
            'Company Name' => 'AL Sydbank',
        ];

        $response = $this->postJson('/api/v1/webhook/leads', $payload);

        $response->assertStatus(401)
            ->assertJson([
                'error' => 'unauthenticated',
                'message' => 'Invalid or missing API key. Webhooks require a secret API key with webhooks:post scope.',
            ]);
    }

    public function test_rejects_webhook_request_with_invalid_token(): void
    {
        $payload = [
            'Full Name' => 'Frank Mortensen',
            'Job Title' => 'Deputy CEO',
            'Title Tier' => 'C-Level',
            'Corporate Work Email' => 'frank@example.com',
            'Company Name' => 'AL Sydbank',
        ];

        $response = $this->withHeaders([
            'X-API-Key' => 'lb_sec_invalid_key_xyz',
        ])->postJson('/api/v1/webhook/leads', $payload);

        $response->assertStatus(401);
    }

    public function test_accepts_and_ingests_lead_with_valid_bearer_token(): void
    {
        $payload = [
            'Full Name' => 'Frank Mortensen',
            'Job Title' => 'Deputy CEO',
            'Title Tier' => 'C-Level',
            'Corporate Work Email' => 'frank@example.com',
            'Email Status' => '✅ Valid email',
            'Company Name' => 'AL Sydbank',
            'Clean Root Domain' => 'al-sydbank.dk',
            'Website Status' => 'HTTP 200 OK',
            'Executive LinkedIn URL' => 'https://www.linkedin.com/in/frank-mortensen',
            'Company LinkedIn Page' => 'https://www.linkedin.com/company/al-sydbank',
            'Industry Classification' => 'Banking / Financial Services',
            'Employee Headcount' => '53',
            'HQ Location' => 'Aabenraa, Southern Denmark, Denmark',
        ];

        $response = $this->withHeaders([
            'X-API-Key' => $this->apiKey,
        ])->postJson('/api/v1/webhook/leads', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'message' => 'Lead created successfully.',
                'data' => [
                    'full_name' => 'Frank Mortensen',
                    'job_title' => 'Deputy CEO',
                    'title_tier' => 'C-Level',
                    'corporate_email' => 'frank@example.com',
                    'company_name' => 'AL Sydbank',
                    'clean_root_domain' => 'al-sydbank.dk',
                    'industry_classification' => 'Banking / Financial Services',
                    'employee_headcount' => 53,
                    'country' => 'Denmark',
                    'ingestion_channel' => 'n8n',
                    'status' => 'new',
                ],
            ]);

        $this->assertDatabaseHas('leads', [
            'corporate_email' => 'frank@example.com',
        ]);
        $this->assertDatabaseHas('companies', [
            'name' => 'AL Sydbank',
            'employee_headcount' => 53,
        ]);
        $this->assertDatabaseHas('countries', [
            'name' => 'Denmark',
        ]);
    }

    public function test_rejects_duplicate_corporate_email(): void
    {
        app(LeadIngestionService::class)->ingest([
            'full_name' => 'Existing Lead',
            'corporate_email' => 'duplicate@example.com',
            'company_name' => 'Existing Corp',
            'title_tier' => 'C-Level',
        ]);

        $payload = [
            'Full Name' => 'New Guy Same Email',
            'Corporate Work Email' => 'duplicate@example.com',
            'Company Name' => 'Some Company',
        ];

        $response = $this->withHeaders([
            'X-API-Key' => $this->apiKey,
        ])->postJson('/api/v1/webhook/leads', $payload);

        $response->assertStatus(409)
            ->assertJson([
                'duplicate_field' => 'corporate_email',
                'duplicate_fields' => ['corporate_email'],
            ])
            ->assertJsonStructure([
                'message',
                'duplicate_field',
                'duplicate_fields',
                'errors' => ['corporate_email'],
            ]);
    }

    public function test_accepts_and_normalizes_contact_number(): void
    {
        $payload = [
            'Full Name' => 'Phone Lead',
            'Corporate Work Email' => 'phone@example.com',
            'Company Name' => 'Telecom Corp',
            'Contact Number' => '+1 (555) 234-5678',
        ];

        $response = $this->withHeaders([
            'X-API-Key' => $this->apiKey,
        ])->postJson('/api/v1/webhook/leads', $payload);

        $response->assertStatus(201);
        $this->assertDatabaseHas('leads', [
            'corporate_email' => 'phone@example.com',
            'contact_number' => '+15552345678',
        ]);
    }

    public function test_rejects_duplicate_contact_number(): void
    {
        app(LeadIngestionService::class)->ingest([
            'full_name' => 'First Lead',
            'corporate_email' => 'first@example.com',
            'company_name' => 'First Corp',
            'contact_number' => '+15559998888',
        ]);

        $payload = [
            'Full Name' => 'Second Lead Different Email',
            'Corporate Work Email' => 'second@example.com',
            'Company Name' => 'Second Corp',
            'Contact Number' => '+1 (555) 999-8888', // Same phone, formatted differently
        ];

        $response = $this->withHeaders([
            'X-API-Key' => $this->apiKey,
        ])->postJson('/api/v1/webhook/leads', $payload);

        $response->assertStatus(409)
            ->assertJson([
                'duplicate_field' => 'contact_number',
                'duplicate_fields' => ['contact_number'],
            ])
            ->assertJsonStructure([
                'message',
                'duplicate_field',
                'duplicate_fields',
                'errors' => ['contact_number'],
            ]);
    }

    public function test_rejects_simultaneous_duplicate_email_and_phone(): void
    {
        app(LeadIngestionService::class)->ingest([
            'full_name' => 'Original Lead',
            'corporate_email' => 'both@example.com',
            'company_name' => 'Both Corp',
            'contact_number' => '+15557776666',
        ]);

        $payload = [
            'Full Name' => 'Duplicate Both',
            'Corporate Work Email' => 'both@example.com',
            'Company Name' => 'Different Corp',
            'Contact Number' => '+1-555-777-6666',
        ];

        $response = $this->withHeaders([
            'X-API-Key' => $this->apiKey,
        ])->postJson('/api/v1/webhook/leads', $payload);

        $response->assertStatus(409)
            ->assertJson([
                'duplicate_field' => 'multiple',
                'duplicate_fields' => ['corporate_email', 'contact_number'],
            ])
            ->assertJsonStructure([
                'message',
                'duplicate_field',
                'duplicate_fields',
                'errors' => ['corporate_email', 'contact_number'],
            ]);
    }

    public function test_validates_required_fields_in_single_webhook(): void
    {
        $response = $this->withHeaders([
            'X-API-Key' => $this->apiKey,
        ])->postJson('/api/v1/webhook/leads', [
            'Job Title' => 'Random Job',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors(['Full Name']);
    }

    public function test_bulk_lead_ingestion(): void
    {
        $payload = [
            'leads' => [
                [
                    'Full Name' => 'Lead One',
                    'Corporate Work Email' => 'lead1@example.com',
                    'Company Name' => 'Corp One',
                    'HQ Location' => 'Lisbon, Lisbon, Portugal',
                ],
                [
                    'Full Name' => 'Lead Two',
                    'Corporate Work Email' => 'lead2@example.com',
                    'Company Name' => 'Corp Two',
                    'HQ Location' => 'Dublin, Dublin, Ireland',
                ],
            ],
        ];

        $response = $this->withHeaders([
            'X-API-Key' => $this->apiKey,
        ])->postJson('/api/v1/webhook/leads/bulk', $payload);

        $response->assertStatus(201)
            ->assertJson([
                'summary' => [
                    'inserted' => 2,
                    'duplicates' => 0,
                    'errors' => 0,
                    'total' => 2,
                ],
            ]);

        $this->assertDatabaseHas('leads', ['corporate_email' => 'lead1@example.com']);
        $this->assertDatabaseHas('countries', ['name' => 'Portugal']);
        $this->assertDatabaseHas('leads', ['corporate_email' => 'lead2@example.com']);
        $this->assertDatabaseHas('countries', ['name' => 'Ireland']);
    }

    public function test_bulk_webhook_validation_errors(): void
    {
        // Empty payload
        $res1 = $this->withHeaders(['X-API-Key' => $this->apiKey])
            ->postJson('/api/v1/webhook/leads/bulk', []);
        $res1->assertStatus(422)->assertJsonValidationErrors(['leads']);

        // Empty leads array
        $res2 = $this->withHeaders(['X-API-Key' => $this->apiKey])
            ->postJson('/api/v1/webhook/leads/bulk', ['leads' => []]);
        $res2->assertStatus(422)->assertJsonValidationErrors(['leads']);

        // Missing fields inside item
        $res3 = $this->withHeaders(['X-API-Key' => $this->apiKey])
            ->postJson('/api/v1/webhook/leads/bulk', [
                'leads' => [
                    ['Job Title' => 'Missing details'],
                ],
            ]);
        $res3->assertStatus(207)
            ->assertJsonPath('summary.inserted', 0)
            ->assertJsonPath('summary.errors', 1)
            ->assertJsonPath('summary.total', 1);
    }
}
