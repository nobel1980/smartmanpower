"""ARQ worker entrypoint: `arq app.workers.WorkerSettings`.

Job functions (extraction, embeddings, matching) are added from Milestone 4.
Every job must carry tenant_id from the verified service JWT, never from a body.
"""

from typing import Any, ClassVar

from arq.connections import RedisSettings

from app.config import get_settings


async def ping(ctx: dict[str, Any]) -> str:
    """No-op job used to verify the worker is wired up."""
    return "pong"


class WorkerSettings:
    functions: ClassVar[list[Any]] = [ping]
    redis_settings = RedisSettings.from_dsn(get_settings().redis_url)
