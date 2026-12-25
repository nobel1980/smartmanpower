from fastapi.testclient import TestClient

from app.config import Settings, get_settings
from app.main import app
from app.workers import WorkerSettings, ping

client = TestClient(app)


def test_health_returns_ok() -> None:
    response = client.get("/health")

    assert response.status_code == 200
    assert response.json() == {"status": "ok"}


def test_ready_reports_unavailable_when_redis_is_down() -> None:
    app.dependency_overrides[get_settings] = lambda: Settings(redis_url="redis://127.0.0.1:1/0")
    try:
        response = client.get("/ready")
    finally:
        app.dependency_overrides.clear()

    assert response.status_code == 503
    assert response.json()["redis"] == "down"


async def test_worker_ping_job() -> None:
    assert await ping({}) == "pong"
    assert ping in WorkerSettings.functions
