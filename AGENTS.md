# Agent Instructions

All AI coding agents (Claude Code, Cursor, Copilot, Antigravity, etc.) must follow
the master rules in [CLAUDE.md](./CLAUDE.md) and the app-specific rules in:

- `apps/core/CLAUDE.md` — Laravel (system of record)
- `apps/ai/CLAUDE.md` — FastAPI (AI service)
- `apps/web/CLAUDE.md` — Next.js (web / PWA)

Start every session with:
> Read CLAUDE.md, docs/DOMAIN.md and the app CLAUDE.md. Propose a plan before coding.
