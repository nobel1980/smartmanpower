# @smartmanpower/contracts

Shared, versioned JSON Schemas for the Laravel ↔ FastAPI AI job contract.

- `schemas/ai-job-request.v1.schema.json` — body of `POST /v1/jobs/{type}` (Laravel → FastAPI).
  `tenant_id` is **not** in the body; it comes from the service JWT.
- `schemas/ai-job-callback.v1.schema.json` — body of `POST /internal/ai/callbacks`
  (FastAPI → Laravel), HMAC-signed, idempotent on `job_id` + `attempt`.
- `schemas/passport-extraction.v1.schema.json` — `result` payload for `passport_extraction`.

Rules:
- Never change a published version; add `vN+1` instead.
- FastAPI Pydantic models (`apps/ai/app/schemas/`) and Laravel DTOs must mirror these.
