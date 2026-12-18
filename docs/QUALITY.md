# Vibe Coding Workflow and Quality Gates

## D1. Session pattern
1. **Context:** "Read CLAUDE.md and docs/DOMAIN.md."
2. **Plan:** "Propose a plan with files to change and tests. Wait for my approval."
3. **Implement:** one vertical slice only.
4. **Verify:** "Run make check and show failures."
5. **Review:** "Review your diff for tenant isolation, authorization, PII logging, and missing tests."
6. **Record:** update docs and ADRs.
7. **Commit** with a clear message, then start a fresh session for the next slice.

## D2. Reusable prompt snippets

**Security review**
```
Review this diff as a security engineer. Check: tenant_id and RLS on new tables, authorization on every endpoint, mass-assignment, PII in logs, unsigned URLs, SQL injection, and missing leakage tests. List findings by severity.
```

**Migration review**
```
Review this migration for RLS enablement, FORCE RLS, indexes starting with tenant_id, NUMERIC money types, foreign keys that cross tenants, and rollback safety.
```

**Refactor**
```
Refactor without changing behavior. Keep all tests green. No new dependencies. Show the plan first.
```

**Bug fix**
```
Reproduce with a failing test first, then fix, then show that the test passes.
```

**Bangla UI check**
```
Audit this screen for hardcoded strings, truncated Bangla text, number formatting, and font fallback.
```

## D3. Definition of done (every PR)
- [ ] Migration includes RLS and indexes.
- [ ] Policy and permission checks exist and are tested.
- [ ] Cross-tenant leakage test added.
- [ ] Audit log entries for sensitive actions.
- [ ] No PII in logs or error messages.
- [ ] i18n keys for bn and en.
- [ ] OpenAPI regenerated and the TS client rebuilt.
- [ ] Lint, types, and tests pass in CI.
- [ ] Docs or ADR updated.

## D4. Common pitfalls and guards

| Pitfall | Guard |
|---|---|
| The AI forgets tenant scoping on a new table | `enableTenantRls` helper plus CI check (`make rls-check`) that fails if any table with `tenant_id` lacks RLS |
| The AI invents visa or accounting rules | `OPEN_QUESTIONS.md` and domain review by an experienced agency operator |
| Giant multi-feature prompts | One vertical slice per session |
| Float money or mutable ledger | Ledger tests and DB grants removing UPDATE and DELETE on journal tables |
| LLM output trusted blindly | Confidence thresholds, review queue, eval set |
| FastAPI gets tenant_id from the body | Reject in code review. Only JWT claims are allowed |
| Secrets pasted into prompts | `.env` only, secret scanning in CI |
