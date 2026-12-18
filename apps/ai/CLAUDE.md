# FastAPI AI Service Rules (apps/ai)

- Stateless HTTP; async job workers (ARQ). No user sessions.
- Verify the service JWT on every request. `tenant_id` comes only from the JWT.
- One Pydantic schema per document type in `app/schemas/`. Version them (`schema_version`).
- Extraction: deterministic parsers first (e.g. passport MRZ with checksum validation),
  then LLM vision fallback, then cross-field validation, then confidence score.
- Below-threshold results are flagged `needs_review`. Never silently auto-accept.
- All LLM calls go through LiteLLM. Record tokens and cost per tenant in `ai_usage` events.
  Enforce quotas before calling.
- Matching: hard filters first (SQL), then vector similarity (`tenant_id` in the same query),
  then optional LLM rerank with explanations.
- Agent tools are an allowlist. The agent must not state money, visa guarantees or legal
  claims. It escalates instead.
- Verify identity (phone plus passport challenge) before disclosing any PII.
- Callbacks to Laravel are HMAC-signed and idempotent (`job_id` plus `attempt`).
- Tests: pytest with recorded fixtures, an eval set with accuracy report, prompt regression tests.

## Stack
Python 3.12, FastAPI, Pydantic v2, uv, Ruff, mypy, pytest, ARQ, LiteLLM, LangGraph,
pgvector (HNSW, `tenant_id` first), OpenTelemetry, Langfuse.

## Expected layout
```
app/
  main.py          # FastAPI app, /health, /ready
  auth.py          # service JWT verification
  callbacks.py     # HMAC callback client
  workers.py       # ARQ WorkerSettings
  schemas/         # versioned Pydantic schemas (mirror packages/contracts)
  extraction/      # mrz.py, vision.py, validators.py
  matching/
  agent/           # LangGraph graph, tools allowlist, guardrails
  llm/             # LiteLLM wrapper, quota + usage metering
tests/
evals/
```
