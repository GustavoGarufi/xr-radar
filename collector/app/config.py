from functools import lru_cache
from pathlib import Path

from pydantic_settings import BaseSettings, SettingsConfigDict


class Settings(BaseSettings):
    model_config = SettingsConfigDict(env_file=".env", extra="ignore")

    collector_service_token: str = "dev-collector-token-change-me"
    collector_mode: str = "fixture"
    fixtures_dir: Path = Path("/fixtures")
    collector_clock: str | None = None
    github_token: str | None = None
    github_api_base: str = "https://api.github.com"
    github_user_agent: str = "XR-Radar-Collector/1.0 (+https://github.com/GustavoGarufi/xr-radar)"
    webxr_source_url: str = "https://www.w3.org/TR/webxr/"
    webxr_live_enabled: bool = False
    webxr_fixture: str = "webxr.html"
    connect_timeout_seconds: float = 3.0
    request_deadline_seconds: float = 15.0
    max_response_bytes: int = 8 * 1024 * 1024
    fixture_scenario: str = "default"
    search_pace_enabled: bool = False


@lru_cache
def get_settings() -> Settings:
    return Settings()
