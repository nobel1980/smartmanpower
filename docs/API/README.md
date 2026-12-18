# API Specs

OpenAPI exports, one per service. Do not edit by hand — regenerate.

| File | Source | Command |
|---|---|---|
| `core.openapi.json` | Laravel (Scramble) | `make api-client` |
| `ai.openapi.json` | FastAPI (`/openapi.json`) | export from running service |

The TypeScript client in `packages/api-client` is generated from `core.openapi.json`.
