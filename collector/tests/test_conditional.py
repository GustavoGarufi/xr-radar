import httpx

from app.config import Settings
from app.upstream import LiveTransport


def test_conditional_request_reuses_etag_and_cached_payload(monkeypatch):
    calls: list[httpx.Request] = []

    def handler(request: httpx.Request) -> httpx.Response:
        calls.append(request)
        if request.headers.get("If-None-Match") == '"abc123"':
            return httpx.Response(
                304,
                headers={"ETag": '"abc123"', "X-RateLimit-Remaining": "4999"},
            )
        return httpx.Response(
            200,
            json={"id": 42, "full_name": "demo/repo", "private": False},
            headers={"ETag": '"abc123"', "X-RateLimit-Remaining": "4998"},
        )

    _install_mock_client(monkeypatch, handler)
    transport = LiveTransport(_live_settings())

    first = transport.repository("42")
    second = transport.repository("42")

    assert first.payload["full_name"] == "demo/repo"
    assert second.payload["full_name"] == "demo/repo"
    assert second.status_code == 304
    assert len(calls) == 2
    assert calls[0].headers.get("If-None-Match") is None
    assert calls[1].headers.get("If-None-Match") == '"abc123"'
    assert "authorization" in {key.lower() for key in calls[1].headers}


def test_conditional_miss_without_cache_refetches(monkeypatch):
    calls: list[str | None] = []

    def handler(request: httpx.Request) -> httpx.Response:
        calls.append(request.headers.get("If-None-Match"))
        if request.headers.get("If-None-Match"):
            return httpx.Response(304, headers={"ETag": '"stale"'})
        return httpx.Response(
            200,
            json={"id": 7, "full_name": "demo/fresh"},
            headers={"ETag": '"fresh"', "X-RateLimit-Remaining": "4990"},
        )

    _install_mock_client(monkeypatch, handler)
    transport = LiveTransport(_live_settings())
    transport._conditional["/repositories/7"] = {"etag": '"stale"'}

    result = transport.repository("7")

    assert result.payload["full_name"] == "demo/fresh"
    assert calls == ['"stale"', None]


def _live_settings() -> Settings:
    return Settings(
        collector_mode="live",
        github_api_base="https://api.github.com",
        github_token="test-token",
        github_user_agent="XR-Radar-Collector-Test",
    )


def _install_mock_client(monkeypatch, handler) -> None:
    real_client = httpx.Client

    class MockClient(real_client):
        def __init__(self, *args, **kwargs):
            kwargs["transport"] = httpx.MockTransport(handler)
            super().__init__(*args, **kwargs)

    monkeypatch.setattr(httpx, "Client", MockClient)
