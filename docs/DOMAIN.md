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

## Entity detail (to be filled)

<!--
### candidates
| Column | Type | Notes |
|---|---|---|
| id | uuid | PK |
| tenant_id | uuid | NOT NULL, RLS |
| passport_no_encrypted | text | encrypted cast |
| passport_no_bidx | text | HMAC blind index |
...
-->
