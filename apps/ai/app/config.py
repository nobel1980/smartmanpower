from functools import lru_cache

from pydantic import Field, SecretStr
from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    """Service configuration, read from environment variables only (never hardcoded)."""

    model_config = SettingsConfigDict(env_file=".env", extra="ignore")

    app_name: str = "smartmanpower-ai"
    redis_url: str = "redis://localhost:6379/1"
    database_url: SecretStr | None = None
    core_internal_url: str = "http://laravel-app:8000"

    # Used from Milestone 4 (service JWT verification, HMAC callbacks).
    ai_service_jwt_secret: SecretStr | None = Field(default=None)
    ai_callback_hmac_secret: SecretStr | None = Field(default=None)


@lru_cache
def get_settings() -> Settings:
    return Settings()
