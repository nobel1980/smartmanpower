# PRD — ProbashiAI / SmartManpower

> Status: v0 (derived from the Vibe Coding Playbook). Expand per module with user
> stories and acceptance criteria before building each milestone.

## 1. Product brief
A SaaS platform where many independent recruitment agencies (manpower and
Hajj/travel) each run their business in an isolated workspace. The platform owner
manages onboarding, plans, billing, entitlements and AI usage.

## 2. Primary users

| Role | Needs |
|---|---|
| Platform owner | Onboard agencies, plans, billing, feature flags, AI quotas, monitoring, support |
| Agency admin | Branches, staff, roles, workflows, branding, reports |
| Recruiter / operator | Candidates, demands, pipeline, documents, processing |
| Accountant | Ledger, receivables, commissions, payouts |
| Field agent / sub-agent | Add candidates, upload documents, check status (mobile) |
| Candidate | Check visa status and submit documents via WhatsApp |

## 3. Core objectives
- Scalable agency-focused SaaS.
- Bangladesh and international recruitment operations.
- Strict agency-level data isolation.
- AI automation of repetitive work (CV and document processing, matching, WhatsApp).
- Configurable recruitment workflows.
- Reliable financial accounting.
- Future mobile and enterprise deployments.

## 4. Non-goals for MVP
- Native mobile apps (PWA first)
- SSO
- Dedicated-DB tier
- Public marketplace
- Payment gateway integrations beyond manual entry

## 5. Modules (to be detailed)

| Module | Milestone | Stories / acceptance criteria |
|---|---|---|
| Tenancy, auth, RBAC, audit | M1 | TODO |
| Platform admin, plans, feature gates | M1 | TODO |
| Candidates | M2 | TODO |
| Documents | M2 | TODO |
| Employers & demands | M2 | TODO |
| Configurable pipeline | M2 | TODO |
| Reports v1 | M2 | TODO |
| Processing (passport, GAMCA, visa, training, fingerprint, BMET, flights) | M3 | TODO |
| Ledger | M3 | TODO |
| Receivables & commissions | M3 | TODO |
| Platform billing | M3 | TODO |
| AI extraction & CV parsing | M4 | TODO |
| Matching | M5 | TODO |
| WhatsApp inbox & agent | M5 | TODO |
| Hajj / Umrah module | TBD | Separate spec — see OPEN_QUESTIONS.md |

## 6. Story template

```
### <Module>: <Story title>
As a <role>, I want <capability> so that <outcome>.

Acceptance criteria
- [ ] ...
- [ ] Tenant isolation: tenant B cannot see/modify tenant A data
- [ ] Permission: only <roles> can perform the action
- [ ] Audit: sensitive changes logged
- [ ] i18n: bn + en
```
