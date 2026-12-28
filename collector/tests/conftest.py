import os
from pathlib import Path

import pytest
from fastapi.testclient import TestClient

FIXTURES = Path(__file__).resolve().parents[2] / "fixtures"


@pytest.fixture
def client(monkeypatch):
    monkeypatch.setenv("COLLECTOR_SERVICE_TOKEN", "test-service-token")
    monkeypatch.setenv("COLLECTOR_MODE", "fixture")
    monkeypatch.setenv("FIXTURES_DIR", str(FIXTURES))
    monkeypatch.setenv("COLLECTOR_CLOCK", "2026-12-20T12:00:00Z")
    monkeypatch.setenv("FIXTURE_SCENARIO", "default")
    monkeypatch.delenv("GITHUB_TOKEN", raising=False)
    from app.config import get_settings

    get_settings.cache_clear()
    from app.pacing import reset_search_pacer

    reset_search_pacer()
    from app.main import app

    with TestClient(app) as test_client:
        yield test_client
    reset_search_pacer()
    get_settings.cache_clear()


@pytest.fixture
def auth_header():
    return {"Authorization": "Bearer test-service-token"}
