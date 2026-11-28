# API Reference

> **Audience**: Developers integrating with the API, n8n operators configuring webhooks, and external consumers.
>
> **Base URL**: All API routes are prefixed with `/api/v1/`.

---

## Table of Contents

- [Authentication](#authentication)
  - [Webhook Token (n8n)](#1-webhook-token-for-n8n-and-automation)
  - [Sanctum Token (Frontend)](#2-sanctum-token-for-the-frontend-dashboard)
  - [API Key (External)](#3-api-key-for-external-consumers)
- [Webhook Routes](#webhook-routes-n8n--automation)
- [Auth Routes](#auth-routes)
- [Lead Routes](#lead-routes-sanctum-protected)
- [Tag Routes](#tag-routes-sanctum-protected)
- [Stats Routes](#stats-routes-sanctum-protected)
- [Customer Portal API (API Key Management)](#customer-portal-api-api-key-management)
- [Admin Tier Management API](#admin-tier-management-api-sanctum-admin-only)
- [External Routes](#external-routes-api-key-protected)
- [Filter Parameters](#filter-parameters)
- [Error Codes & Troubleshooting](#error-codes--troubleshooting)

---

## Authentication

### 1. Webhook Authentication (for n8n and Automation Pipelines)

**Who uses this**: n8n workflows, Python scraper bots, and automated ETL pipelines.

Webhook authentication is powered by standard **Secret API Keys** (`lb_sec_...`) possessing the `webhooks:post` scope. Static `.env` tokens have been completely eliminated in favor of database-backed, rate-limited, and audited credentials.

A deterministic test key is seeded in all testing and development environments:
- **Plaintext Key**: `lb_sec_n8n_test_automation_key`
- **Scope Required**: `webhooks:post`
- **Tier**: `developer` (2,400 req/min, unmasked fields)

**How to send it** (choose one):

```http
X-API-Key: lb_sec_n8n_test_automation_key
```

```http
Authorization: Bearer lb_sec_n8n_test_automation_key
```

> **For n8n operators**: In your HTTP Request node, add an authentication header with name `X-API-Key` and value `<your-secret-key>` (or `Authorization: Bearer <your-secret-key>`).

**What happens if it's invalid or lacks scope**:
- Missing key or invalid hash → `401 Unauthorized`
- Key exists but lacks `webhooks:post` scope → `403 Forbidden` (`{"error": "unauthorized", "message": "API key lacks required scope: webhooks:post"}`)

---

### 2. Sanctum Token (for Frontend Sessions)

**Who uses this**: The React customer portal for session management.

1. **Login** by POSTing credentials to `/api/v1/auth/login`
2. **Receive** a bearer token in the response
3. **Use** the token on all subsequent requests: `Authorization: Bearer <sanctum-token>`

Default test personas (seeded on deploy):
- `admin@leadsboard.local` (Developer / Admin, password: `password`)
- `free@leadsboard.local` (Free Client, password: `password`)
- `pro@leadsboard.local` (Pro / Growth Client, password: `password`)
- `enterprise@leadsboard.local` (Enterprise Client, password: `password`)

---

### 3. API Key Architecture (Tiers, Scopes, and Rate Limits)

**Who uses this**: Customer integrations, third-party developers, and automated services.

API keys use distinct cryptographic prefixes to indicate their capabilities:
- **Secret Keys (`lb_sec_...`)**: Server-side integrations. Can perform mutations (`leads:write`, `leads:delete`, `webhooks:post`).
- **Public Keys (`lb_pub_...`)**: Client-side widgets. Restricted strictly to read-only scopes (`leads:read`, `tags:read`, `stats:read`).

Keys are evaluated against the owner's **Subscription Tier**:

| Tier | Rate Limit | Daily Limit | Max Keys | Field Masking | Allowed Scopes |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Free Client (`free`)** | 60 req/min | 5,000 req | 3 | `contact_number: null` | Read-only (`leads:read`, `tags:read`, `stats:read`) |
| **Pro / Growth (`pro`)** | 300 req/min | 50,000 req | 10 | Unmasked | Read, write, delete, export |
| **Enterprise (`enterprise`)**| 1,200 req/min | 500,000 req | 50 | Unmasked | All client scopes + bulk operations |
| **Developer (`developer`)** | 2,400 req/min | 1,000,000 req| 100 | Unmasked | Full wildcard (`*`) & `webhooks:post` |

**Rate Limit Headers Returned on Every Call**:

| Header | Meaning |
|---|---|
| `X-RateLimit-Limit` | Your requests-per-minute limit |
| `X-RateLimit-Remaining` | Requests remaining in the current 1-minute window |
| `X-RateLimit-Reset` | Unix timestamp when the rate limit window resets |
| `Retry-After` | (Only on 429) Seconds to wait before retrying |

---

## Webhook Routes (n8n / Automation)

All webhook routes require a **Secret API Key** with the `webhooks:post` scope.

### POST `/api/v1/webhook/leads` — Ingest a Single Lead

Creates one lead in the system. This is the primary endpoint for n8n to send scraped leads.

**Request body** (accepts both n8n-style and snake_case field names):

| Field (n8n-style) | Field (snake_case) | Type | Required | Description |
|---|---|---|---|---|
| `Full Name` | `full_name` | string | ✅ Yes | Person's full name |
| `Corporate Work Email` | `corporate_email` | string (email) | ✅ Yes | Work email (**unique identifier** — duplicate emails trigger `409 Conflict`) |
| `Company Name` | `company_name` | string | ✅ Yes | Company name |
| `Contact Number` / `Phone` | `contact_number` | string | No | Direct contact number (**unique identifier** when present — duplicate numbers trigger `409 Conflict`). Normalized automatically. |
| `Job Title` | `job_title` | string | No | Person's job title |
| `Title Tier` | `title_tier` | string | No | `C-Level`, `VP-Level`, `Director-Level`, or `Other` (auto-normalized) |
| `Email Status` | `email_status` | string | No | Verification result (e.g., `"✅ Valid email"`) |
| `Clean Root Domain` | `clean_root_domain` | string | No | Company website domain (auto-cleaned: strips `http://`, `www.`) |
| `Website Status` | `website_status` | string | No | HTTP status of company website (e.g., `"HTTP 200 OK"`) |
| `Executive LinkedIn URL` | `executive_linkedin_url` | string (URL) | No | Person's LinkedIn profile URL |
| `Company LinkedIn Page` | `company_linkedin_page` | string (URL) | No | Company's LinkedIn page URL |
| `Industry Classification` | `industry_classification` | string | No | Industry name (auto-created if new) |
| `Employee Headcount` | `employee_headcount` | integer/string | No | Number of employees (non-numeric chars stripped) |
| `HQ Location` | `hq_location` | string | No | Location string like `"Aabenraa, Southern Denmark, Denmark"` |
| — | `country` | string | No | Country name (auto-extracted from HQ Location if not provided) |
| `Tags` / `Tag` | `tags` | string/array | No | Comma-separated tag names or array of names/IDs |
| — | `status` | string | No | Lead status: `new` (default), `reviewed`, `qualified`, `rejected` |
| — | `notes` | string | No | Freeform notes |

**Example request (n8n-style)**:

```json
{
  "Full Name": "Frank Mortensen",
  "Job Title": "Deputy CEO",
  "Title Tier": "C-Level",
  "Corporate Work Email": "frank@al-sydbank.dk",
  "Contact Number": "+45 74 37 37 37",
  "Email Status": "✅ Valid email",
  "Company Name": "AL Sydbank",
  "Clean Root Domain": "al-sydbank.dk",
  "Website Status": "HTTP 200 OK",
  "Executive LinkedIn URL": "https://linkedin.com/in/frank-mortensen",
  "Company LinkedIn Page": "https://linkedin.com/company/al-sydbank",
  "Industry Classification": "Banking / Financial Services",
  "Employee Headcount": "53",
  "HQ Location": "Aabenraa, Southern Denmark, Denmark",
  "Tags": "VIP, Q3 Campaign"
}
```

**Success response** (`201 Created`):

```json
{
  "message": "Lead created successfully.",
  "data": {
    "id": 42,
    "full_name": "Frank Mortensen",
    "corporate_email": "frank@al-sydbank.dk",
    "contact_number": "+4574373737",
    "company_name": "AL Sydbank",
    "country": "Denmark",
    "ingestion_channel": "n8n",
    "status": "new",
    "tag_names": ["VIP", "Q3 Campaign"],
    "..."
  }
}
```

**Error responses**:

| Status | When | Response |
|---|---|---|
| `409 Conflict` | Corporate email already exists | `{"status": "conflict", "error": "Duplicate lead detected: Email ... already exists in the database.", "duplicate_field": "corporate_email", "duplicate_fields": ["corporate_email"]}` |
| `409 Conflict` | Contact number already exists | `{"status": "conflict", "error": "Duplicate lead detected: Contact number ... already exists in the database.", "duplicate_field": "contact_number", "duplicate_fields": ["contact_number"]}` |
| `409 Conflict` | Both email and phone collide | `{"status": "conflict", "error": "Duplicate lead detected: Email ... and contact number ... already exist in the database.", "duplicate_field": "multiple", "duplicate_fields": ["corporate_email", "contact_number"]}` |
| `422 Unprocessable` | Required fields missing / invalid | `{"message": "...", "errors": {"Full Name": [...]}}` |
| `401 Unauthorized` | Invalid/missing webhook token | `{"message": "Invalid or missing webhook token."}` |

---

### POST `/api/v1/webhook/leads/bulk` — Bulk Ingest Leads

Creates multiple leads at once. Used for batch imports from n8n.

**Request body**:

```json
{
  "leads": [
    {
      "Full Name": "Lead One",
      "Corporate Work Email": "lead1@example.com",
      "Company Name": "Corp One"
    },
    {
      "Full Name": "Lead Two",
      "Corporate Work Email": "lead2@example.com",
      "Company Name": "Corp Two"
    }
  ]
}
```

**Limits**: Max 500 leads per batch.

**Response** (`201` if all succeeded, `207 Multi-Status` if some failed):

```json
{
  "message": "Bulk import complete: 2 inserted, 0 duplicates, 0 errors.",
  "summary": {
    "inserted": 2,
    "duplicates": 0,
    "errors": 0,
    "total": 2
  },
  "results": [
    {"index": 0, "success": true, "duplicate": false, "errors": [], "lead_id": 43},
    {"index": 1, "success": true, "duplicate": false, "errors": [], "lead_id": 44}
  ]
}
```

---

### POST `/api/v1/webhook/leads/bulk-delete` — Bulk Delete via Webhook

Deletes leads matching criteria. Useful for n8n cleanup workflows.

**Request body** (provide at least one selector):

| Field | Type | Description |
|---|---|---|
| `lead_ids` or `ids` | array | Specific lead IDs (integers) or range strings (e.g. `[1, 2, "101-199"]`) |
| `id_ranges` | string[] | Array of ID range strings (e.g. `["101-199", "250-255"]`) |
| `id_from` / `id_to` | integer | Optional ID minimum and maximum bounds |
| `emails` | string[] | Specific email addresses or domain wildcards (e.g. `["lead@corp.com", "@demodomain.com"]`) |
| `email_domain` | string | Exact email domain match (e.g. `"demodomain.com"` — protects `.net`) |
| `email_domains` | string[] | Array of exact email domains |
| `email_pattern` | string | SQL wildcard pattern (e.g. `"%@demodomain.%"` or `"%@test%"`) |
| `tag` | string | Delete all leads with this tag |
| `tags` | string[] | Delete all leads with any of these tags |
| `channel` or `ingestion_channel` | string | Delete leads from this channel (`n8n`, `api`, `csv_import`, `manual`) |
| `status` | string | Delete leads with this status (`new`, `reviewed`, `qualified`, `rejected`) |
| `date_from` / `date_to` | date (Y-m-d) | Single continuous creation date window |
| `date_ranges` | array | Array of multiple date windows (e.g. `[{"from": "...", "to": "..."}]`) |
| `confirm` | boolean | If no selector is given, must be `true` to delete all |

> [!NOTE]
> All selectors are combined with SQL `AND`. Only records matching every supplied condition are deleted (e.g. `status: "rejected"` + `email_domain: "demodomain.com"`).

**Response** (`200`):

```json
{
  "message": "Bulk delete complete: 15 leads deleted.",
  "deleted_count": 15,
  "deleted_ids": [1, 2, 3, "..."],
  "criteria": {"status": "rejected", "email_domain": "demodomain.com"}
}
```

> [!TIP]
> For role-specific recipes (n8n node setup, date-range cleanups, non-tag targeting, and CLI commands), see the dedicated [Lead Cleanup & Bulk Operations Guide](./05-LEAD-CLEANUP-AND-OPERATIONS.md).

---

### POST `/api/v1/webhook/leads/bulk-tag` — Bulk Tag via Webhook

Apply, remove, or sync tags across multiple leads. Supports the same rich targeting selectors as bulk-delete.

**Request body**:

| Field | Type | Description |
|---|---|---|
| **Target selectors** (at least one required): | | |
| `lead_ids` or `ids` | array | Specific lead IDs or range strings (e.g. `[1, 2, "10-20"]`) |
| `id_ranges` | string[] | Array of ID range strings (e.g. `["101-199"]`) |
| `emails` | string[] | Target by email addresses or domain wildcards (`@domain.com`) |
| `email_domain` | string | Target by exact email domain (`"company.com"`) |
| `email_pattern` | string | Target by SQL wildcard pattern (`"%@demo%"`) |
| `filter_tag` | string | Target all leads that have this tag |
| `channel` / `ingestion_channel` | string | Target leads from this channel |
| `status` | string | Target leads with this status |
| `date_from` / `date_to` / `date_ranges` | date/array | Target leads created in date range(s) |
| **Tag operations** (at least one required): | | |
| `add_tags` or `tags` | string[] | Tags to add (without removing existing) |
| `remove_tags` | string[] | Tags to remove |
| `sync_tags` | string[] | Replace all tags with exactly these (overwrite mode) |

**Example** — add "VIP" to leads 1, 2, 3:

```json
{
  "lead_ids": [1, 2, 3],
  "add_tags": ["VIP"]
}
```

**Example** — remove "Test" tag from all n8n leads:

```json
{
  "channel": "n8n",
  "remove_tags": ["Test"]
}
```

**Response** (`200`):

```json
{
  "message": "Bulk tag complete: 3 leads updated.",
  "updated_count": 3,
  "lead_ids": [1, 2, 3],
  "operations": {
    "added": ["VIP"],
    "removed": null,
    "synced": null
  }
}
```

---

## Auth Routes

### POST `/api/v1/auth/login` — Login *(Public)*

**Request**:

```json
{
  "email": "admin@leadsboard.local",
  "password": "password"
}
```

**Response** (`200`):

```json
{
  "message": "Login successful.",
  "data": {
    "token": "1|abc123def456...",
    "user": {
      "id": 1,
      "name": "Admin",
      "email": "admin@leadsboard.local",
      "role": "admin"
    }
  }
}
```

**Error**: `401` with `{"message": "Invalid credentials."}`

---

### POST `/api/v1/auth/logout` — Logout *(Sanctum)*

Revokes the current bearer token.

**Response** (`200`): `{"message": "Logged out successfully."}`

---

### GET `/api/v1/auth/me` — Get Current User *(Sanctum)*

**Response** (`200`):

```json
{
  "data": {
    "id": 1,
    "name": "Admin",
    "email": "admin@leadsboard.local",
    "role": "admin"
  }
}
```

---

## Lead Routes (Sanctum-Protected)

All require `Authorization: Bearer <sanctum-token>`.

### GET `/api/v1/leads` — List Leads (Paginated)

Returns a paginated, filterable list of leads with all related data.

**Query parameters**:

| Param | Type | Default | Description |
|---|---|---|---|
| `per_page` | int | 25 | Results per page (max 100) |
| `sort_by` | string | `created_at` | Sort column (see below) |
| `sort_dir` | string | `desc` | Sort direction: `asc` or `desc` |
| *[Filter params]* | | | See [Filter Parameters](#filter-parameters) |

**Sortable columns**: `id`, `full_name`, `job_title`, `title_tier`, `corporate_email`, `email_status`, `status`, `ingestion_channel`, `created_at`, `company_name`, `clean_root_domain`, `website_status`, `industry_classification`, `country`, `employee_headcount`

**Response** (`200`): Standard Laravel paginated response with `data`, `links`, `meta`.

---

### GET `/api/v1/leads/{id}` — Get Single Lead

**Response** (`200`):

```json
{
  "data": {
    "id": 42,
    "full_name": "Frank Mortensen",
    "job_title": "Deputy CEO",
    "title_tier": "C-Level",
    "corporate_email": "frank@al-sydbank.dk",
    "email_status": "✅ Valid email",
    "executive_linkedin_url": "https://linkedin.com/in/frank-mortensen",
    "ingestion_channel": "n8n",
    "status": "new",
    "notes": null,
    "company_name": "AL Sydbank",
    "clean_root_domain": "al-sydbank.dk",
    "website_status": "HTTP 200 OK",
    "company_linkedin_page": "https://linkedin.com/company/al-sydbank",
    "industry_classification": "Banking / Financial Services",
    "employee_headcount": 53,
    "hq_location": "Aabenraa, Southern Denmark, Denmark",
    "country": "Denmark",
    "tag_names": ["VIP", "Q3 Campaign"],
    "tags": [
      {"id": 4, "name": "VIP", "slug": "vip", "type": "public", "color": "#10b981"}
    ],
    "company": { "..." },
    "created_at": "2026-09-01T10:30:00.000000Z"
  }
}
```

**Error**: `404` if not found.

---

### POST `/api/v1/leads` — Create a Lead

Same payload as the webhook single-lead endpoint. Channel is recorded as `api` instead of `n8n`.

---

### PUT `/api/v1/leads/{id}` — Update a Lead

All fields are optional (send only what you want to change).

**Request body**:

| Field | Type | Validation |
|---|---|---|
| `full_name` | string | max 255 |
| `job_title` | string | max 255 |
| `title_tier` | string | Must be one of: `C-Level`, `VP-Level`, `Director-Level`, `Other` |
| `corporate_email` | email | Must be unique (excluding current lead) |
| `email_status` | string | max 100 |
| `company_name` | string | max 255 |
| `clean_root_domain` | string | max 255 |
| `website_status` | string | max 100 |
| `executive_linkedin_url` | URL | max 500 |
| `company_linkedin_page` | URL | max 500 |
| `industry_classification` | string | max 255 |
| `employee_headcount` | integer | min 0 |
| `hq_location` | string | max 500 |
| `country` | string | max 255 |
| `status` | string | Must be one of: `new`, `reviewed`, `qualified`, `rejected` |
| `notes` | string | max 5000 |
| `tags` | array/string | Tag names, IDs, or objects |

**Response** (`200`):

```json
{
  "message": "Lead updated successfully.",
  "data": { "..." }
}
```

---

### DELETE `/api/v1/leads/{id}` — Delete a Lead

**Response** (`200`): `{"message": "Lead deleted successfully."}`

---

### POST `/api/v1/leads/bulk-delete` — Bulk Delete Leads

Same payload and behavior as the webhook bulk-delete endpoint.

### DELETE `/api/v1/leads/bulk` — Bulk Delete (Alternate Method)

Same as above, using DELETE method instead of POST.

### POST `/api/v1/leads/bulk-tag` — Bulk Tag Leads

Same payload and behavior as the webhook bulk-tag endpoint.

---

### GET `/api/v1/leads/export/csv` — Export Leads as CSV

Downloads a CSV file of filtered leads. Accepts all [filter parameters](#filter-parameters) as query params.

**Response**: `text/csv` file download. UTF-8 with BOM for Excel compatibility.

**CSV columns**: ID, Full Name, Job Title, Title Tier, Corporate Email, Contact Number, Email Status, Company Name, Clean Root Domain, Website Status, Executive LinkedIn URL, Company LinkedIn Page, Industry Classification, Employee Headcount, HQ Location, Country, Ingestion Channel, Status, Notes, Created At

---

### POST `/api/v1/leads/import/csv` — Upload and Import Leads via CSV

Upload a CSV file directly from the dashboard. Each row is parsed, mapped, validated, deduplicated across corporate email and contact numbers, and audited into an ingestion batch.

**Request**: `multipart/form-data`
- `file` (file, required): CSV file (`.csv`, `.txt`, max 10MB).
- `channel` (string, optional): Ingestion channel identifier (defaults to `csv_upload`).

**Response** (`200 OK`):

```json
{
  "message": "CSV import processed: 10 imported, 2 duplicates skipped, 1 errors.",
  "batch_id": "9d1b46f2-498c-4fa2-9b2f-9811e5a5101a",
  "total": 13,
  "inserted": 10,
  "duplicates": 2,
  "errors": 1,
  "duplicates_detail": [
    {
      "row": 4,
      "email": "lead4@corp.com",
      "contact_number": "+15551234567",
      "duplicate_field": "contact_number",
      "duplicate_fields": ["contact_number"],
      "reason": "Duplicate lead detected: Contact number +15551234567 already exists in the database."
    }
  ],
  "errors_detail": [
    {
      "row": 7,
      "errors": ["The full name field is required."]
    }
  ]
}
```

---

### GET `/api/v1/leads/filters` — Get Available Filter Options

Returns all valid filter values for building dropdown menus in the UI.

**Response** (`200`):

```json
{
  "industries": ["Banking / Financial Services", "IT / Technology", "..."],
  "title_tiers": ["C-Level", "VP-Level", "Director-Level", "Other"],
  "statuses": ["new", "reviewed", "qualified", "rejected"],
  "countries": ["Denmark", "Germany", "Ireland", "..."],
  "channels": ["n8n", "manual", "api", "csv_import"],
  "tags": [
    {"id": 1, "name": "Test", "slug": "test", "type": "system", "color": "#ef4444"},
    {"id": 4, "name": "VIP", "slug": "vip", "type": "public", "color": "#10b981"}
  ],
  "headcount_ranges": {
    "1-10": "1 – 10 (Startup / Micro)",
    "11-50": "11 – 50 (Small Team)",
    "51-200": "51 – 200 (Mid-Market)",
    "201-500": "201 – 500 (Upper Mid-Market)",
    "501-1000": "501 – 1,000 (Large)",
    "1000+": "1,000+ (Enterprise)"
  },
  "website_statuses": [
    {"value": "200", "label": "Active Website (200 OK)"},
    {"value": "error", "label": "Issues / Unreachable"}
  ],
  "email_statuses": [
    {"value": "valid", "label": "Verified / Valid Email"},
    {"value": "invalid", "label": "Invalid / Catch-all"}
  ]
}
```

---

## Tag Routes (Sanctum-Protected)

### GET `/api/v1/tags` — List All Tags

**Query parameters**:

| Param | Type | Description |
|---|---|---|
| `type` | string | Filter by `public` or `system` |
| `search` | string | Search tag name, slug, or description |

**Response**: `{"data": [{"id": 1, "name": "VIP", "slug": "vip", "type": "public", "color": "#10b981", "leads_count": 23}, "..."]}`

### POST `/api/v1/tags` — Create a Tag

**Request**:

```json
{
  "name": "Hot Lead",
  "type": "public",
  "color": "#ef4444",
  "description": "Leads flagged for immediate follow-up"
}
```

| Field | Required | Validation |
|---|---|---|
| `name` | ✅ Yes | Unique, max 100 chars |
| `type` | No | `public` (default) or `system` |
| `color` | No | Hex color code (e.g., `#ef4444`) |
| `description` | No | Max 255 chars |

### GET `/api/v1/tags/{id}` — Get Single Tag

### DELETE `/api/v1/tags/{id}` — Delete a Tag

---

## Stats Routes (Sanctum-Protected)

### GET `/api/v1/stats/summary` — Dashboard Summary

```json
{
  "status": "success",
  "data": {
    "total_leads": 1234,
    "today": 5,
    "this_week": 42,
    "this_month": 180,
    "status_counts": {
      "new": 800,
      "reviewed": 200,
      "qualified": 150,
      "rejected": 84
    },
    "ingestion_metrics": {
      "total_ingested": 1234,
      "duplicates_prevented": 38,
      "by_source": {
        "n8n": 1050,
        "csv_upload": 150,
        "api": 34
      }
    },
    "data_quality": {
      "incomplete_records": 12,
      "missing_phone": 310,
      "missing_linkedin": 45,
      "unverified_corporate_email": 80,
      "missing_company_domain": 20
    },
    "recent_batches": [
      {
        "id": 1,
        "batch_id": "9d1b46f2-498c-4fa2-9b2f-9811e5a5101a",
        "source": "csv_upload",
        "file_name": "q3_nordics_leads.csv",
        "total_records": 100,
        "inserted_count": 92,
        "duplicate_count": 6,
        "error_count": 2,
        "status": "completed",
        "created_at": "2026-09-10T14:30:00.000000Z"
      }
    ]
  }
}
```

### GET `/api/v1/stats/by-industry` — Leads by Industry

### GET `/api/v1/stats/by-title-tier` — Leads by Title Tier

### GET `/api/v1/stats/by-status` — Leads by Status

### GET `/api/v1/stats/by-country` — Leads by Country

### GET `/api/v1/stats/timeline` — Lead Timeline

**Query parameter**: `days` (int, default 30, max 365) — how many days of history to return.

```json
{
  "data": [
    {"date": "2026-09-01", "count": 15},
    {"date": "2026-09-02", "count": 23}
  ],
  "range": {"from": "2026-08-10", "to": "2026-09-09", "days": 30}
}
```

---

## Customer Portal API (API Key Management)

Used by the React Customer Portal (`/developer`) for authenticated subscribers to manage their own keys within their plan ceiling. Protected by Sanctum (`auth:sanctum`).

### 1. `GET /api/developer/api-keys` — List Owned Keys + Plan Metadata
Returns all active and revoked keys owned by the user, alongside active tier limits and allowable scopes.

**Response (`200 OK`)**:
```json
{
  "data": [
    {
      "id": 12,
      "name": "Production Webhook",
      "key_type": "secret",
      "prefix": "lb_sec_9f82...",
      "rate_limit_per_minute": 300,
      "is_active": true,
      "created_at": "2026-11-01T10:00:00.000000Z",
      "scopes": ["leads:read", "leads:write"]
    }
  ],
  "meta": {
    "total": 1,
    "max_keys": 10,
    "tier": "pro",
    "tier_name": "Pro / Growth",
    "rate_limit_per_minute": 300,
    "allowed_scopes": ["leads:read", "leads:write", "leads:delete", "leads:export", "tags:read", "tags:write", "tags:delete", "stats:read"]
  }
}
```

### 2. `POST /api/developer/api-keys` — Create API Key
Generates a new key pair. Plaintext key is returned **only once**.

**Request Body**:
```json
{
  "name": "Integration Key",
  "key_type": "secret",
  "scopes": ["leads:read", "leads:write"],
  "rate_limit_per_minute": 150
}
```

**Constraints Enforced**:
- Rate limit cannot exceed tier maximum (`422 Unprocessable`).
- Scopes cannot exceed tier entitlements (`403 Forbidden`).
- Total active keys cannot exceed tier `max_keys` (`422 Unprocessable`).

### 3. `POST /api/developer/api-keys/{id}/rotate` — Rotate Secret Key
Regenerates the plaintext secret and hashes the new token while preserving key name and permissions.

### 4. `DELETE /api/developer/api-keys/{id}` — Revoke Key
Permanently deletes or deactivates the key.

### 5. `GET /api/developer/traces` — Audit Trace Logs
Returns the user's execution traces with latency, method, path, status, and IP address.

---

## Admin Tier Management API (Sanctum Admin-Only)

Administrative REST endpoints under `/api/v1/admin/tiers` for managing subscription tiers, quotas, scopes, and field restrictions. Requires authenticated user with `role: admin`.

### 1. `GET /api/v1/admin/tiers` — List All Tiers
Returns all tiers with assigned scopes, field restrictions, subscription count, and governing API key count.

**Response (`200 OK`)**:
```json
{
  "data": [
    {
      "id": 1,
      "slug": "free",
      "name": "Free Client",
      "rate_limit_per_minute": 60,
      "daily_request_limit": 5000,
      "max_keys": 3,
      "can_export": false,
      "can_bulk_operations": false,
      "scopes": ["leads:read", "tags:read", "stats:read"],
      "subscriptions_count": 12,
      "api_keys_count": 8,
      "created_at": "2026-11-01T00:00:00.000000Z",
      "updated_at": "2026-11-01T00:00:00.000000Z"
    }
  ],
  "meta": {
    "total": 4
  }
}
```

### 2. `GET /api/v1/admin/tiers/{id}` — Get Single Tier Details
Returns complete tier configuration including detailed `field_restrictions`.

### 3. `POST /api/v1/admin/tiers` — Create New Tier
Creates a tier atomically inside a database transaction, attaching specified scopes and field restrictions.

**Request Body**:
```json
{
  "slug": "growth",
  "name": "Growth Tier",
  "rate_limit_per_minute": 500,
  "daily_request_limit": 100000,
  "max_keys": 20,
  "can_export": true,
  "can_bulk_operations": false,
  "scopes": ["leads:read", "leads:write", "leads:export", "tags:read", "tags:write", "stats:read"],
  "field_restrictions": []
}
```

### 4. `PUT /api/v1/admin/tiers/{id}` — Update Tier
Updates tier attributes, synchronizes scopes, and updates field restrictions. Changes immediately invalidate cached keys (`api_key:{hash}`) and active rate limit buckets for zero-downtime reactivity.

### 5. `DELETE /api/v1/admin/tiers/{id}` — Safe Tier Deletion
Safely deletes a tier if and only if it has zero active subscriptions and zero API keys.
- If referenced by users or keys: returns `409 Conflict` with `{"error": "tier_in_use", "message": "Cannot delete tier ... because it has active subscriptions or API keys."}`.
- If unreferenced: returns `200 OK` with `{"success": true, "message": "Tier 'growth' deleted successfully."}`.

---

## External Routes (API Key-Protected)

These routes are for third-party consumers. They are **read-only** plus bulk operations.

| Method | Route | Maps To |
|---|---|---|
| GET | `/api/v1/external/leads` | Same as `GET /api/v1/leads` |
| GET | `/api/v1/external/leads/export/csv` | Same as CSV export |
| GET | `/api/v1/external/leads/filters` | Same as filter options |
| GET | `/api/v1/external/leads/{id}` | Same as single lead view |
| POST | `/api/v1/external/leads/bulk-delete` | Same as bulk delete |
| POST | `/api/v1/external/leads/bulk-tag` | Same as bulk tag |
| GET | `/api/v1/external/tags` | List all tags |
| GET | `/api/v1/external/stats/summary` | Dashboard summary stats |

---

## Filter Parameters

These query parameters work on **any** endpoint that lists or exports leads:

| Param | Type | Description | Example |
|---|---|---|---|
| `search` | string | Multi-token search across name, email, company, domain, title, industry, location, country, tags, status | `search=Frank` |
| `industry` | string | Exact industry name | `industry=Banking / Financial Services` |
| `title_tier` | string | Exact tier value | `title_tier=C-Level` |
| `status` | string | Lead status | `status=new` |
| `country` | string | Country name(s), comma-separated | `country=Denmark,Germany` |
| `ingestion_channel` | string | Source channel | `ingestion_channel=n8n` |
| `tag` | string | Single tag name or slug | `tag=vip` |
| `tags` | string/array | Multiple tags (comma-separated string or array) | `tags=vip,high-priority` |
| `headcount_range` | string | Predefined range | `headcount_range=51-200` |
| `headcount_min` | int | Minimum headcount | `headcount_min=50` |
| `headcount_max` | int | Maximum headcount | `headcount_max=200` |
| `website_status` | string | `200` (active) or `error` (issues) | `website_status=200` |
| `email_status` | string | `valid` or `invalid` | `email_status=valid` |
| `date_from` | date | Leads created on or after this date (Y-m-d) | `date_from=2026-09-01` |
| `date_to` | date | Leads created on or before this date (Y-m-d) | `date_to=2026-09-30` |

**Search behavior**: The `search` parameter tokenizes by comma. Each token must match somewhere across all searchable fields (AND logic between tokens). So `search=Frank,Denmark` means "must match Frank AND Denmark".

---

## Error Codes & Troubleshooting

### HTTP Status Codes

| Code | Meaning | When You'll See It |
|---|---|---|
| `200 OK` | Success | Reads, updates, deletes |
| `201 Created` | Resource created | Creating a lead or tag |
| `207 Multi-Status` | Partial success | Bulk import where some leads failed |
| `401 Unauthorized` | Auth failed | Missing/invalid token, API key, or credentials |
| `404 Not Found` | Resource doesn't exist | Invalid lead or tag ID |
| `409 Conflict` | Duplicate | Lead with this email already exists |
| `422 Unprocessable Entity` | Validation failed | Missing required fields or invalid data |
| `429 Too Many Requests` | Rate limited | API key exceeded its rate limit |
| `500 Internal Server Error` | Server crash | Bug in the code or database issue |
| `503 Service Unavailable` | Webhook secret not configured | Server has no `WEBHOOK_SECRET` set |

### Common Problems & Fixes

#### "Invalid or missing webhook token" (401)

**Cause**: The token you're sending doesn't match `WEBHOOK_SECRET` in the server's `.env`.

**Fix**:
1. Check that your n8n HTTP node has `Authorization: Bearer <token>` set correctly
2. Verify the token matches the `WEBHOOK_SECRET` value in the target environment's `.env`
3. Make sure there are no extra spaces or line breaks in the token

#### "Duplicate lead — this email already exists" (409)

**Cause**: A lead with this `corporate_email` is already in the database.

**Fix**: This is expected behavior — the system prevents duplicates. If you need to update the existing lead, use `PUT /api/v1/leads/{id}` instead.

#### "Rate limit exceeded for this API key" (429)

**Cause**: Your API key has exceeded its allowed requests per minute.

**Fix**:
1. Check the `Retry-After` header for when you can try again
2. Ask an admin to increase the key's `rate_limit_per_minute` in the dashboard
3. Set rate limit to `0` for unlimited access

#### Validation errors (422)

**Cause**: Required fields are missing or data is in the wrong format.

**Fix**: Check the `errors` object in the response — it tells you exactly which fields have issues and why.

```json
{
  "message": "The given data was invalid.",
  "errors": {
    "Full Name": ["Full name is required."],
    "Corporate Work Email": ["Corporate email must be a valid email address."]
  }
}
```

#### CORS errors in the browser

**Cause**: The frontend origin isn't in the `CORS_ALLOWED_ORIGINS` environment variable.

**Fix**: Add the frontend's URL to `CORS_ALLOWED_ORIGINS` in the backend's `.env`. Multiple origins are comma-separated. Wildcards are supported (e.g., `https://*.vercel.app`).

#### "No admin user found in database" on Blade dashboard login

**Cause**: The admin user seeder hasn't run.

**Fix**: Run `php artisan db:seed --class=AdminUserSeeder` or set `SEED_ADMIN=true` in the environment and redeploy.
