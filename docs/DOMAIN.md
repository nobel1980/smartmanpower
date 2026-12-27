# Domain Model

> Bounded contexts and invariants. Expand each entity with fields and relationships
> before implementing its milestone. Every table below is a **tenant table** (has
> `tenant_id` + RLS) unless it is in the *Platform* context.

## Bounded contexts

### Platform (not RLS-scoped; platform-admin guard only)
`tenants`, `plans`, `plan_features`, `subscriptions`, `platform_invoices`,
`usage_meters`, `ai_quota_policies`, `feature_flags`, `support_tickets`.

### Agency setup
`branches`, `departments`, `users`, `roles`, `permissions`, `tenant_settings`, `branding`.

### Recruitment
`employers`, `employer_contacts`, `demands`, `demand_positions` (trade, quantity,
salary, age/gender/experience requirements), `candidates`, `candidate_documents`,
`candidate_experiences`, `candidate_skills`, `sub_agents`,
`applications` (candidate × demand position).

### Configurable pipeline
`pipeline_definitions`, `pipeline_stages`, `stage_transitions` (required fields,
required documents, permitted roles, auto-actions), `application_stage_history`.

### Processing
`passports`, `medical_records` (GAMCA), `visa_applications`, `training_records`,
`fingerprint_records`, `bmet_clearances`, `manpower_cards`, `flight_tickets`,
`processing_tasks`.

### Finance (immutable and balanced)
`accounts` (chart of accounts), `journal_entries`, `journal_lines`, `receivables`,
`payment_schedules`, `commissions`, `payouts`, `exchange_rates`.

### Communication
`channels`, `whatsapp_accounts`, `conversations`, `messages`, `templates`,
`handoffs`, `opt_ins`.

### AI
`ai_jobs`, `extraction_results`, `review_queue_items`, `embeddings`, `match_runs`,
`match_results`, `ai_usage_events`.

### Cross-cutting
`audit_logs`, `notifications`, `files`, `webhook_events`.

```mermaid
erDiagram
  TENANTS ||--o{ BRANCHES : has
  TENANTS ||--o{ CANDIDATES : owns
  EMPLOYERS ||--o{ DEMANDS : issues
  DEMANDS ||--o{ DEMAND_POSITIONS : contains
  CANDIDATES ||--o{ APPLICATIONS : applies
  DEMAND_POSITIONS ||--o{ APPLICATIONS : receives
  PIPELINE_DEFINITIONS ||--o{ PIPELINE_STAGES : defines
  APPLICATIONS ||--o{ APPLICATION_STAGE_HISTORY : tracks
  APPLICATIONS ||--o{ PROCESSING_TASKS : requires
  JOURNAL_ENTRIES ||--|{ JOURNAL_LINES : balances
```

## Key invariants
1. Money is `NUMERIC(18,4)` with a currency code on every row. Never floats.
2. Journal entries sum to zero per currency. Posted entries are never updated or
   deleted — reversals only.
3. Pipeline stages are data, not enums.
4. Passport numbers, national IDs and medical results are encrypted at field level,
   with a blind index (HMAC) for exact-match search.
5. Every state change on a sensitive entity writes an audit log row
   (who, what, before, after, IP, request id).

## Entity detail

### tenants (platform-level, NOT RLS-scoped)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| name | varchar(255) | Display name |
| slug | varchar(255) | UNIQUE; used as subdomain `<slug>.<central_domain>` |
| status | varchar(32) | `active` or `suspended`, indexed |
| settings | jsonb | Default `{}` |
| created_at / updated_at | timestamp | |

### platform_users (platform-level, NOT RLS-scoped)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| name | varchar(255) | |
| email | varchar(255) | UNIQUE |
| email_verified_at | timestamp | nullable |
| password | varchar(255) | hashed |
| is_active | boolean | default `true` |
| remember_token | varchar(100) | nullable |
| created_at / updated_at | timestamp | |

### users (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), indexed, UNIQUE(`tenant_id`, `id`) |
| name | varchar(255) | |
| email | varchar(255) | UNIQUE(`tenant_id`, `email`) |
| email_verified_at | timestamp | nullable |
| password | varchar(255) | hashed |
| two_factor_secret | text | nullable, encrypted cast, hidden |
| two_factor_recovery_codes | text | nullable, encrypted array cast, hidden |
| two_factor_confirmed_at | timestamp | nullable |
| remember_token | varchar(100) | nullable |
| created_at / updated_at | timestamp | |

### password_reset_tokens (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| tenant_id | uuid | NOT NULL, default `app.current_tenant_id()`, FK -> `tenants.id` (RESTRICT), part of PK |
| email | varchar(255) | part of PK (`tenant_id`, `email`) |
| token | varchar(255) | hashed reset token |
| created_at | timestamp | nullable |

### permissions (global capability catalog, NOT RLS-scoped)
| Column | Type | Notes |
|---|---|---|
| id | bigint | PK |
| name | varchar(255) | UNIQUE(`name`, `guard_name`) |
| guard_name | varchar(255) | `web` |
| created_at / updated_at | timestamp | |

### roles (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | bigint | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), indexed, UNIQUE(`tenant_id`, `id`) |
| name | varchar(255) | UNIQUE(`tenant_id`, `name`, `guard_name`) |
| guard_name | varchar(255) | `web` |
| created_at / updated_at | timestamp | |

### model_has_roles / model_has_permissions (tenant-scoped pivots, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), indexed, part of PK |
| role_id / permission_id | bigint | FK -> `roles.id` / `permissions.id` (CASCADE), part of PK |
| model_id | uuid | part of PK, indexed with `model_type` |
| model_type | varchar(255) | part of PK |

### branches (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), indexed, UNIQUE(`tenant_id`, `id`) |
| name | varchar(255) | |
| code | varchar(32) | UNIQUE(`tenant_id`, `code`) |
| city | varchar(255) | nullable |
| is_active | boolean | default `true` |
| created_at / updated_at | timestamp | |

### audit_logs (tenant-scoped, FORCE RLS, append-only)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), indexed, UNIQUE(`tenant_id`, `id`) |
| event | varchar(64) | e.g. `created`, `updated`, `deleted`, `viewed` |
| auditable_type | varchar(255) | nullable |
| auditable_id | uuid | nullable |
| actor_type | varchar(255) | nullable |
| actor_id | uuid | nullable |
| before | jsonb | nullable, redacted diff |
| after | jsonb | nullable, redacted diff |
| ip_address | varchar(45) | nullable |
| user_agent | varchar(512) | nullable |
| request_id | varchar(100) | nullable (`X-Request-Id`) |
| created_at | timestamp | NOT NULL (no `updated_at`; UPDATE/DELETE revoked from `app_runtime` + `app.forbid_mutation()` trigger) |

### plans (platform-level, NOT RLS-scoped)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| code | varchar(64) | UNIQUE (`starter`, `growth`, `enterprise`) |
| name | varchar(255) | |
| description | text | nullable |
| monthly_price | numeric(18,4) | never float |
| currency | char(3) | default `BDT` |
| is_active | boolean | default `true` |
| sort_order | integer | default `0` |
| created_at / updated_at | timestamp | |

### plan_features (platform-level, NOT RLS-scoped)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| plan_id | uuid | FK -> `plans.id` (CASCADE) |
| feature_key | varchar(100) | UNIQUE(`plan_id`, `feature_key`) |
| enabled | boolean | default `false` |
| limit_value | integer | nullable |
| config | jsonb | default `{}` |
| created_at / updated_at | timestamp | |

### subscriptions (platform-level, NOT RLS-scoped — exempt in `rls_coverage.sql`)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | FK -> `tenants.id` (RESTRICT) |
| plan_id | uuid | FK -> `plans.id` (RESTRICT) |
| status | varchar(32) | `active`, `trialing`, `past_due`, `canceled` |
| starts_at / ends_at | timestamp | `ends_at` nullable |
| created_at / updated_at | timestamp | |

### feature_flags (platform-level, NOT RLS-scoped — exempt in `rls_coverage.sql`)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | nullable (NULL = global kill-switch), FK -> `tenants.id` (RESTRICT) |
| feature_key | varchar(100) | UNIQUE(`tenant_id`, `feature_key`) NULLS NOT DISTINCT |
| enabled | boolean | |
| limit_value | integer | nullable |
| created_at / updated_at | timestamp | |

### Platform billing & usage metering (platform-level, NOT RLS-scoped — exempt in `rls_coverage.sql`)
Strictly separated from tenant accounting (`accounts`, `journal_entries`, `journal_lines`).

| Table | Purpose | Key columns & invariants |
|---|---|---|
| `platform_invoices` | SaaS billing headers | `invoice_no` UNIQUE, `tenant_id`, `subscription_id`, `billing_period_start/end`, `currency`, `subtotal_amount`/`tax_amount`/`total_amount`/`paid_amount` (`NUMERIC(18,4)`), `status` (`draft`/`issued`/`paid`/`past_due`/`void`), `due_date`, `issued_at`, `paid_at`, `payment_method`, `payment_reference` |
| `platform_invoice_lines` | Invoice breakdown | `platform_invoice_id`, `line_type` (`subscription`/`usage_overage`/`credit`/`adjustment`), `meter_key`, `quantity`, `unit_price`, `amount`, `line_no` |
| `usage_meters` | Monthly rollups | UNIQUE(`tenant_id`, `meter_key`, `period_month`), `used_units`, `quota_limit`, `overage_units`, `last_recorded_at` |
| `usage_events` | Raw idempotent events | `tenant_id`, `meter_key`, `period_month`, `units > 0`, partial UNIQUE(`tenant_id`, `idempotency_key`), `metadata` jsonb |
| `ai_quota_policies` | Per-tenant caps & pricing | UNIQUE(`tenant_id`, `meter_key`), `monthly_limit`, `hard_cap`, `overage_unit_price NUMERIC(18,4)`, `currency`, `warn_threshold_pct` |

### pipeline_definitions (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| name | varchar(255) | |
| slug | varchar(64) | UNIQUE(`tenant_id`, `slug`) |
| is_default / is_active | boolean | |
| created_at / updated_at | timestamp | |

### pipeline_stages (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| pipeline_definition_id | uuid | composite FK (`tenant_id`, `pipeline_definition_id`) -> `pipeline_definitions` (CASCADE) |
| name | varchar(255) | |
| code | varchar(64) | UNIQUE(`tenant_id`, `pipeline_definition_id`, `code`) |
| position | smallint | unsigned |
| is_terminal | boolean | default `false` |
| color | varchar(24) | nullable |
| is_rejection | boolean | default `false` |
| created_at / updated_at | timestamp | |

### stage_transitions (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT) |
| pipeline_definition_id / from_stage_id / to_stage_id | uuid | composite FKs (`CASCADE`), UNIQUE edge per pipeline |
| required_fields / required_documents / allowed_roles / auto_tasks | jsonb | default `[]` |
| require_verified_documents / requires_note / is_active | boolean | |
| created_at / updated_at | timestamp | |

### applications (tenant-scoped, FORCE RLS, soft deletes)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| application_code | varchar(32) | UNIQUE(`tenant_id`, `application_code`) |
| candidate_id / demand_id / demand_position_id / pipeline_definition_id / current_stage_id | uuid | composite tenant-safe FKs; partial UNIQUE (`tenant_id`, `candidate_id`, `demand_position_id`) WHERE `deleted_at IS NULL` |
| branch_id / assigned_to / created_by | uuid | nullable, composite tenant-safe FKs |
| stage_entered_at | timestamp | NOT NULL |
| notes | text | nullable |
| created_at / updated_at / deleted_at | timestamp | |

### application_stage_history (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT) |
| application_id | uuid | composite FK -> `applications` (CASCADE) |
| from_stage_id / to_stage_id / moved_by | uuid | composite tenant-safe FKs (`from_stage_id` nullable on intake) |
| transition_id | uuid | nullable snapshot UUID |
| note / auto_tasks_created | text / jsonb | |
| moved_at | timestamp | NOT NULL |
| created_at / updated_at | timestamp | |

### application_tasks (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT) |
| application_id / stage_id / created_by | uuid | composite tenant-safe FKs |
| title / category / assigned_role | varchar | |
| status | varchar(24) | `open`, `completed`, `cancelled` |
| due_at / completed_at | timestamp | nullable |
| created_at / updated_at | timestamp | |

### sub_agents (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| name | varchar(255) | |
| code | varchar(32) | UNIQUE(`tenant_id`, `code`) |
| phone / email / district | varchar | nullable |
| branch_id | uuid | nullable, composite FK (`tenant_id`, `branch_id`) -> `branches` |
| is_active | boolean | default `true` |
| created_at / updated_at | timestamp | |

### candidates (tenant-scoped, FORCE RLS, soft deletes)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| candidate_code | varchar(32) | UNIQUE(`tenant_id`, `candidate_code`) |
| branch_id / sub_agent_id / created_by | uuid | nullable, composite tenant-safe FKs |
| full_name / father_name / mother_name | varchar | personal info |
| date_of_birth / gender / marital_status / nationality / religion / education_level / primary_trade | mixed | profile |
| phone / phone_normalized / alternate_phone / email / district / address | mixed | contact (`phone_normalized` indexed with `tenant_id`) |
| passport_no_encrypted / passport_no_bidx / passport_no_last4 / passport_expiry_date | mixed | encrypted cast + HMAC blind index (partial UNIQUE where non-null & not deleted) |
| national_id_encrypted / national_id_bidx / national_id_last4 | mixed | encrypted cast + HMAC blind index |
| notes | text | nullable |
| created_at / updated_at / deleted_at | timestamp | |

### candidate_skills (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT) |
| candidate_id | uuid | composite FK (`tenant_id`, `candidate_id`) -> `candidates` (CASCADE) |
| name | varchar(120) | |
| level | varchar(32) | nullable (`beginner`, `intermediate`, `expert`) |
| years_of_experience | smallint | unsigned, nullable |
| created_at / updated_at | timestamp | |

### candidate_experiences (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT) |
| candidate_id | uuid | composite FK (`tenant_id`, `candidate_id`) -> `candidates` (CASCADE) |
| job_title / employer_name / country | varchar | |
| start_date / end_date | date | nullable |
| description | text | nullable |
| created_at / updated_at | timestamp | |

### files (tenant-scoped, FORCE RLS, soft deletes)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| disk | varchar(32) | default `s3` |
| storage_key | varchar(512) | UNIQUE(`tenant_id`, `storage_key`); format `tenants/{tenant_id}/documents/{uuid}` |
| original_name | varchar(255) | sanitized filename |
| mime_type | varchar(120) | validated MIME type |
| size_bytes | bigint | unsigned |
| sha256 | char(64) | nullable, computed on finalize |
| upload_status | varchar(24) | `pending_upload`, `uploaded`, `failed` |
| scan_status | varchar(24) | `pending`, `scanning`, `clean`, `infected`, `scan_error`, indexed |
| scan_engine / scan_message / scanned_at | mixed | nullable virus-scan metadata |
| uploaded_by | uuid | nullable, composite FK (`tenant_id`, `uploaded_by`) -> `users` |
| created_at / updated_at / deleted_at | timestamp | |

### candidate_documents (tenant-scoped, FORCE RLS, soft deletes)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| candidate_id | uuid | composite FK (`tenant_id`, `candidate_id`) -> `candidates` (CASCADE) |
| file_id | uuid | UNIQUE(`tenant_id`, `file_id`), composite FK (`tenant_id`, `file_id`) -> `files` (RESTRICT) |
| document_type | varchar(48) | `passport`, `national_id`, `photo`, `gamca_medical`, `police_clearance`, `visa`, `training_certificate`, `bmet_card`, `flight_ticket`, `cv`, `other` |
| title | varchar(255) | nullable |
| document_number_encrypted / document_number_last4 | text / char(4) | nullable, field-level encrypted cast + masked suffix |
| issued_at / expires_at | date | nullable (`expires_at` indexed for scheduler/queries) |
| verification_status | varchar(24) | `pending`, `verified`, `rejected` |
| verified_by / verified_at / rejection_reason | mixed | nullable (`verified_by` composite FK -> `users`) |
| last_expiry_reminded_at / last_expiry_reminder_days | timestamp / smallint | nullable, idempotency tracking for reminder scheduler |
| created_by | uuid | nullable, composite FK (`tenant_id`, `created_by`) -> `users` |
| created_at / updated_at / deleted_at | timestamp | |

### notifications (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| user_id | uuid | composite FK (`tenant_id`, `user_id`) -> `users` (CASCADE) |
| type | varchar(80) | e.g. `document_expiry_reminder` |
| channel | varchar(24) | default `in_app` |
| title / body | varchar(255) / text | PII-free notification content |
| data | jsonb | default `{}` |
| read_at | timestamp | nullable |
| created_at / updated_at | timestamp | |

### employers (tenant-scoped, FORCE RLS, soft deletes)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| employer_code | varchar(32) | UNIQUE(`tenant_id`, `employer_code`) |
| company_name / country / city / industry / license_number / website | varchar | |
| address / notes | text | nullable |
| is_active | boolean | default `true`, indexed |
| created_by | uuid | nullable, composite FK (`tenant_id`, `created_by`) -> `users` |
| created_at / updated_at / deleted_at | timestamp | |

### employer_contacts (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT) |
| employer_id | uuid | composite FK (`tenant_id`, `employer_id`) -> `employers` (CASCADE) |
| name / designation / email / phone / whatsapp | varchar | |
| is_primary | boolean | default `false` |
| created_at / updated_at | timestamp | |

### demands (tenant-scoped, FORCE RLS, soft deletes)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| demand_code | varchar(32) | UNIQUE(`tenant_id`, `demand_code`) |
| employer_id / branch_id / demand_letter_file_id / created_by | uuid | composite tenant-safe FKs |
| title / destination_country | varchar | |
| status | varchar(24) | `draft`, `open`, `on_hold`, `filled`, `closed`, `cancelled`, indexed |
| deadline | date | nullable, indexed |
| status_changed_at | timestamp | nullable |
| notes | text | nullable |
| created_at / updated_at / deleted_at | timestamp | |

### demand_positions (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT) |
| demand_id | uuid | composite FK (`tenant_id`, `demand_id`) -> `demands` (CASCADE) |
| trade | varchar(120) | indexed |
| quantity / filled_quantity | integer | unsigned |
| salary_amount | numeric(18,4) | never float |
| salary_currency | char(3) | ISO currency code |
| gender_requirement | varchar(16) | `any`, `male`, `female` |
| min_age / max_age / min_experience_years | smallint | unsigned, nullable |
| education_requirement / requirements_notes | varchar / text | nullable |
| food_provided / accommodation_provided / overtime_provided | boolean | default `false` |
| deadline | date | nullable |
| created_at / updated_at | timestamp | |

## Reporting views (PostgreSQL `security_invoker = true`)

All reporting views execute with the caller's privileges (`app_runtime`, `NOBYPASSRLS`) so PostgreSQL `FORCE RLS` policies are enforced on every underlying table automatically (failing closed to `0` rows when `app.current_tenant` is unset):

| View | Purpose | Key columns |
|---|---|---|
| `v_report_pipeline_funnel` | Active & reached counts plus average dwell days per pipeline stage | `tenant_id`, `pipeline_definition_id`, `stage_id`, `active_applications_count`, `total_entered_count`, `avg_days_in_stage` |
| `v_report_demand_fill_rate` | Demand-level quota, filled headcount, active applications & fill % | `tenant_id`, `demand_id`, `total_quantity`, `filled_quantity`, `active_applications_count`, `fill_rate_pct` |
| `v_report_document_expiry` | Uploaded, non-infected documents bucketed by expiry window (no raw document numbers) | `tenant_id`, `document_id`, `candidate_id`, `document_type`, `days_remaining`, `expiry_bucket` |
| `v_report_recruiter_performance` | Per-staff recruitment & deployment throughput metrics | `tenant_id`, `user_id`, `candidates_added`, `applications_created`, `transitions_performed`, `deployments_count`, `open_tasks_count`, `completed_tasks_count` |

### processing_tasks (tenant-scoped, FORCE RLS, soft deletes)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| task_code | varchar(32) | UNIQUE(`tenant_id`, `task_code`) |
| application_id | uuid | composite FK -> `applications` (CASCADE) |
| task_type | varchar(40) | `passport`, `gamca_medical`, `visa_application`, `training`, `fingerprint`, `bmet_clearance`, `manpower_card`, `flight_ticket` |
| status | varchar(24) | `pending`, `in_progress`, `submitted`, `passed`, `approved`, `issued`, `failed`, `rejected`, `cancelled` |
| scheduled_at / submitted_at / completed_at / expires_at | date | nullable (`expires_at` indexed) |
| reference_no_encrypted / reference_no_last4 | text / char(4) | nullable, encrypted cast + masked suffix |
| medical_result_encrypted | text | nullable, encrypted cast, never logged |
| metadata | jsonb | default `{}` (non-PII details) |
| auto_transition_stage_id / assigned_to / created_by | uuid | nullable, composite tenant-safe FKs |
| created_at / updated_at / deleted_at | timestamp | |

### processing_task_attachments (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT) |
| processing_task_id / file_id / created_by | uuid | composite tenant-safe FKs; UNIQUE(`tenant_id`, `processing_task_id`, `file_id`) |
| label | varchar(150) | nullable |
| created_at / updated_at | timestamp | |

### processing_transition_rules (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT) |
| pipeline_definition_id / target_stage_id | uuid | composite FKs (`CASCADE`) |
| task_type / trigger_status | varchar(40) / varchar(24) | UNIQUE(`tenant_id`, `pipeline_definition_id`, `task_type`, `trigger_status`) |
| is_active | boolean | default `true` |
| created_at / updated_at | timestamp | |

### accounts (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| code | varchar(32) | UNIQUE(`tenant_id`, `code`) |
| name | varchar(255) | Display label |
| type | varchar(24) | CHECK IN (`asset`, `liability`, `equity`, `revenue`, `expense`) |
| normal_balance | varchar(8) | CHECK IN (`debit`, `credit`) |
| parent_id | uuid | nullable, composite self-FK -> `accounts` (RESTRICT) |
| currency | char(3) | nullable ISO-4217 lock (`NULL` = multi-currency) |
| is_system / is_active | boolean | System accounts protect `code`/`type` from edits |
| description | text | nullable |
| created_at / updated_at | timestamp | |

### fiscal_periods (tenant-scoped, FORCE RLS)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| name | varchar(64) | UNIQUE(`tenant_id`, `name`) |
| start_date / end_date | date | CHECK `end_date >= start_date`; non-overlapping enforced by action |
| status | varchar(16) | CHECK IN (`open`, `locked`); locked periods block `LedgerService::post()` & `reverse()` |
| locked_by / locked_at / lock_reason | uuid / timestamp / text | nullable, composite FK -> `users` (RESTRICT) |
| created_at / updated_at | timestamp | |

### journal_entries (tenant-scoped, FORCE RLS, append-only)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| entry_no | varchar(40) | UNIQUE(`tenant_id`, `entry_no`) |
| entry_date | date | Indexed `(tenant_id, entry_date)` |
| description | varchar(500) | |
| reference_type / reference_id | varchar(80) / uuid | nullable source entity link |
| reverses_entry_id | uuid | nullable, composite self-FK (RESTRICT), partial UNIQUE when non-null (prevents double-reversal) |
| idempotency_key | varchar(120) | nullable, partial UNIQUE when non-null |
| posted_by / posted_at | uuid / timestamp | composite FK -> `users` (RESTRICT) |
| created_at | timestamp | NOT NULL (no `updated_at`; 3-layer immutability via Eloquent + `REVOKE UPDATE/DELETE` + `app.forbid_mutation()`) |

### journal_lines (tenant-scoped, FORCE RLS, append-only)
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, FK -> `tenants.id` (RESTRICT), UNIQUE(`tenant_id`, `id`) |
| journal_entry_id / account_id | uuid | composite FKs -> `journal_entries` / `accounts` (RESTRICT) |
| currency | char(3) | CHECK `^[A-Z]{3}$`; debits must equal credits strictly per currency |
| debit / credit | numeric(18,4) | never float; CHECK non-negative & strictly single-sided (`(debit > 0 AND credit = 0) OR (credit > 0 AND debit = 0)`) |
| memo | varchar(255) | nullable |
| line_no | smallint | unsigned, 1-indexed order within entry |
| created_at | timestamp | NOT NULL (no `updated_at`; 3-layer immutability via Eloquent + `REVOKE UPDATE/DELETE` + `app.forbid_mutation()`) |

### Receivables, Refunds, Commissions & FX (tenant-scoped, FORCE RLS, ledger-driven)
All events post exclusively through `LedgerService::post()` / `LedgerService::reverse()` using exact `bcmath` arithmetic (`NUMERIC(18,4)` money, `NUMERIC(18,8)` FX rates). Cross-currency settlements route through system account `3900` (`FX Currency Clearing`) so every journal entry balances strictly per currency.

| Table | Purpose | Key columns & invariants |
|---|---|---|
| `exchange_rates` | Stored FX rates | `base_currency`, `quote_currency`, `rate NUMERIC(18,8)`, `effective_date`, UNIQUE per pair/date, `rate > 0` |
| `candidate_receivables` | Fee billing header | `receivable_code`, `candidate_id`, `application_id`, `total_amount`, `paid_amount`, `refunded_amount`, `currency`, `status`, `journal_entry_id` (`Dr 1200 / Cr 2100`), `recognition_journal_entry_id` (`Dr 2100 / Cr 4000`) |
| `payment_schedule_items` | Installment schedule | `installment_no`, `label`, `stage_code`, `due_date`, `amount`, `paid_amount`, `status`; sum equals `total_amount` |
| `candidate_receipts` | Candidate payments | `receipt_no`, `amount` (receivable ccy), `paid_amount`/`paid_currency`, `exchange_rate_id`, `applied_rate`, `deposit_account_id`, `journal_entry_id` |
| `candidate_refunds` | Failed-visa/unfit refunds | `refund_no`, `reason_type`, `amount` (capped at net paid minus reserved), `status` (`pending`/`approved`/`paid`), `journal_entry_id` (`Dr 2100 or 4000 / Cr Cash/Bank`) |
| `commission_rules` | Sub-agent rules | `calculation_type` (`fixed`/`percent`/`per_stage`), `fixed_amount`, `percent_rate`, `trigger_stage_code`, `priority`, `is_active` |
| `commissions` | Accrued payables | `commission_code`, `sub_agent_id`, `candidate_id`, `application_id`, `stage_code`, `amount`, `paid_amount`, `status`, partial unique preventing duplicate per-stage accruals, `accrual_journal_entry_id` (`Dr 5000 / Cr 2000`) |
| `commission_payouts` & `commission_payout_items` | Batch & FX payouts | `payout_no`, `total_amount`/`currency`, `paid_amount`/`paid_currency`, `exchange_rate_id`, `applied_rate`, `journal_entry_id` (`Dr 2000 / Cr Cash/Bank`, via `3900` on FX) |
