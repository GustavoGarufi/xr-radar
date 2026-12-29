from uuid import uuid4

RUN = str(uuid4())
UNIT = str(uuid4())


def test_issue_list_keeps_assignees_and_comment_counts(client, auth_header):
    response = client.post(
        "/v1/issue-list",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91001"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    opened = next(item for item in body["items"] if item["external_id"] == "501001")
    closed = next(item for item in body["items"] if item["external_id"] == "501002")
    assert opened["assignee_count"] == 0
    assert opened["comment_count"] == 2
    assert closed["assignee_count"] == 1
    assert closed["assignees"][0]["login"] == "bug-finder"
    assert all("/pull/" not in item["html_url"] for item in body["items"])


def test_fork_list_is_bounded_and_keeps_parent_lineage(client, auth_header):
    response = client.post(
        "/v1/forks",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91002", "per_page": 30, "max_pages": 1},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["full_name"] == "northline/openxr-samples"
    assert body["quota"]["resource"] == "core"
    ids = [item["external_id"] for item in body["items"]]
    assert ids == ["94001", "94002"]
    assert body["items"][0]["parent_external_id"] == "91002"
    assert body["items"][1]["stars"] == 14
    assert body["capped"] is False


def test_fork_list_rate_limit_is_retryable(monkeypatch, auth_header):
    monkeypatch.setenv("COLLECTOR_SERVICE_TOKEN", "test-service-token")
    monkeypatch.setenv("COLLECTOR_MODE", "fixture")
    monkeypatch.setenv("FIXTURE_SCENARIO", "rate_limited")
    from app.config import get_settings

    get_settings.cache_clear()
    from app.main import app
    from fastapi.testclient import TestClient

    with TestClient(app) as limited:
        response = limited.post(
            "/v1/forks",
            headers=auth_header,
            json={"run_id": RUN, "unit_id": UNIT, "external_id": "91002"},
        )
    get_settings.cache_clear()
    assert response.status_code == 429
    assert response.json()["error"]["code"] == "rate_limited"


def test_fork_list_page_cap_is_honest(client, auth_header):
    response = client.post(
        "/v1/forks",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91002", "page": 1, "per_page": 1, "max_pages": 1},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["capped"] is True
    assert body["has_more"] is True
    assert len(body["items"]) == 1
