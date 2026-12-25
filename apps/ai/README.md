# apps/ai — SmartManpower AI service (FastAPI)

Internal only. Rules: [CLAUDE.md](./CLAUDE.md).

```sh
uv sync                                   # install deps (Python 3.12)
uv run uvicorn app.main:app --reload      # http://localhost:8000/health
uv run arq app.workers.WorkerSettings     # async worker
uv run ruff check . && uv run mypy app && uv run pytest
```
