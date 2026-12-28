from uuid import uuid4

RUN = str(uuid4())
UNIT = str(uuid4())


def test_health(client):
    response = client.get("/health")
    assert response.status_code == 200
    assert response.json() == {"status": "ok"}


def test_search_requires_token(client):
    response = client.post(
        "/v1/search",
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "as_of": "2026-12-20T12:00:00Z",
            "topic": "webxr",
            "mode": "new",
            "page": 1,
            "per_page": 10,
        },
    )
    assert response.status_code == 401
    body = response.json()
    assert body["error"]["code"] == "unauthorized"
    assert "test-service-token" not in response.text


def test_search_webxr_includes_zero_star_and_rejects_bad_rows(client, auth_header):
    response = client.post(
        "/v1/search",
        headers=auth_header,
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "as_of": "2026-12-20T12:00:00Z",
            "topic": "webxr",
            "mode": "popular",
            "page": 1,
            "per_page": 10,
        },
    )
    assert response.status_code == 200, response.text
    body = response.json()
    ids = [item["external_id"] for item in body["items"]]
    assert "91001" in ids
    assert "91008" in ids
    assert all(isinstance(item["external_id"], str) for item in body["items"])
    assert body["rejected_count"] >= 1
    zero = next(item for item in body["items"] if item["external_id"] == "91001")
    assert zero["stars"] == 2
    unknown = next((item for item in body["items"] if item["external_id"] == "91015"), None)
    assert unknown is None or unknown["stars"] is None


def test_repository_private_and_missing(client, auth_header):
    private = client.post(
        "/v1/repository",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91012"},
    )
    assert private.status_code == 403
    assert private.json()["error"]["code"] == "private_repository"

    missing = client.post(
        "/v1/repository",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91999"},
    )
    assert missing.status_code == 404
    assert missing.json()["error"]["code"] == "not_found"


def test_languages_fixture_breakdown(client, auth_header):
    response = client.post(
        "/v1/languages",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91008"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    names = [item["name"] for item in body["items"]]
    assert names[0] == "TypeScript"
    assert "JavaScript" in names
    assert body["items"][0]["bytes"] >= body["items"][1]["bytes"]


def test_releases_exclude_drafts(client, auth_header):
    response = client.post(
        "/v1/releases",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91008", "per_page": 10},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    ids = [item["external_release_id"] for item in body["items"]]
    assert "501" in ids
    assert "502" not in ids
    assert "503" in ids


def test_issues_fixture_counts(client, auth_header):
    response = client.post(
        "/v1/issues",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91008", "full_name": "orbitkit/webxr-engine"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["full_name"] == "orbitkit/webxr-engine"
    assert body["open_issues"] == 22
    assert body["open_bugs"] == 0
    assert body["quota"]["resource"] == "search"


def test_webxr_fixture(client, auth_header):
    response = client.post(
        "/v1/webxr",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["title"] == "Example WebXR specification"
    assert body["published_on"] == "2026-06-01"


def test_webxr_live_head_markup_ignores_body_date():
    from app.html_extract import extract_webxr_metadata

    html = """
    <html><body>
      <div class="head">
        <h1 id="title">WebXR Device API</h1>
        <p id="w3c-state">W3C Candidate Recommendation Draft,
          <time class="dt-updated" datetime="2026-12-04">4 December 2026</time>
        </p>
      </div>
      <div class="body">
        <p>Previous version <time datetime="2024-01-15">15 January 2024</time></p>
      </div>
    </body></html>
    """
    metadata = extract_webxr_metadata(html, "https://www.w3.org/TR/webxr/")
    assert metadata["title"] == "WebXR Device API"
    assert metadata["published_on"] == "2026-12-04"


def test_webxr_changed_layout(monkeypatch, auth_header):
    monkeypatch.setenv("COLLECTOR_SERVICE_TOKEN", "test-service-token")
    monkeypatch.setenv("COLLECTOR_MODE", "fixture")
    monkeypatch.setenv("FIXTURES_DIR", str(__import__("pathlib").Path(__file__).resolve().parents[2] / "fixtures"))
    monkeypatch.setenv("COLLECTOR_CLOCK", "2026-12-20T12:00:00Z")
    monkeypatch.setenv("FIXTURE_SCENARIO", "webxr_changed")
    from app.config import get_settings

    get_settings.cache_clear()
    from fastapi.testclient import TestClient
    from app.main import app

    with TestClient(app) as client:
        response = client.post("/v1/webxr", headers=auth_header, json={"run_id": RUN, "unit_id": UNIT})
    get_settings.cache_clear()
    assert response.status_code == 409
    assert response.json()["error"]["code"] == "source_changed"


def test_openapi_lists_contract_operations(client):
    schema = client.get("/openapi.json").json()
    for path in ["/health", "/v1/search", "/v1/repository", "/v1/languages", "/v1/releases", "/v1/issues", "/v1/webxr"]:
        assert path in schema["paths"]
