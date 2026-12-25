from typing import Annotated

from fastapi import Depends, FastAPI, Response, status
from redis.asyncio import Redis

from app.config import Settings, get_settings

app = FastAPI(
    title="SmartManpower AI",
    version="0.1.0",
    # Internal service: never exposed to browsers. Docs are for local dev only.
    docs_url="/docs",
    redoc_url=None,
)

SettingsDep = Annotated[Settings, Depends(get_settings)]


@app.get("/health", tags=["ops"])
async def health() -> dict[str, str]:
    """Liveness: the process is up."""
    return {"status": "ok"}


@app.get("/ready", tags=["ops"])
async def ready(settings: SettingsDep, response: Response) -> dict[str, str]:
    """Readiness: dependencies (Redis) are reachable."""
    client: Redis = Redis.from_url(settings.redis_url)
    try:
        await client.ping()
    except Exception:
        response.status_code = status.HTTP_503_SERVICE_UNAVAILABLE
        return {"status": "unavailable", "redis": "down"}
    finally:
        await client.aclose()
    return {"status": "ok", "redis": "up"}
