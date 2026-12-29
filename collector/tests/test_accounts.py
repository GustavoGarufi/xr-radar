from uuid import uuid4

RUN = str(uuid4())
UNIT = str(uuid4())


def test_repository_keeps_owner_id_and_type(client, auth_header):
    response = client.post(
        "/v1/repository",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91001"},
    )
    assert response.status_code == 200, response.text
    owner = response.json()["repository"]
    assert owner["owner"] == "garufi-labs"
    assert owner["owner_external_id"] == "92001"
    assert owner["owner_type"] == "Organization"


def test_rename_keeps_owner_account_id(client, auth_header):
    response = client.post(
        "/v1/repository",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91009"},
    )
    assert response.status_code == 200, response.text
    body = response.json()["repository"]
    assert body["full_name"] == "signal-yard/xr-hud"
    assert body["owner"] == "signal-yard"
    assert body["owner_external_id"] == "92009"


def test_contributors_resolve_by_id_and_keep_anonymous_remainder(client, auth_header):
    response = client.post(
        "/v1/contributors",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91001"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    ids = [item["account_external_id"] for item in body["items"]]
    assert "93001" in ids
    assert "92001" in ids
    assert body["anonymous_remainder"] == 2
    assert body["available"] is True
    assert all(item["account_external_id"].isdigit() for item in body["items"])


def test_empty_contributors_stay_empty_with_reason(client, auth_header):
    response = client.post(
        "/v1/contributors",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91014"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["items"] == []
    assert body["anonymous_remainder"] is None
    assert body["coverage_reason"] == "empty_repository"


def test_unavailable_contributors_are_not_zero(client, auth_header, monkeypatch):
    monkeypatch.setenv("FIXTURE_SCENARIO", "contributors_unavailable")
    from app.config import get_settings

    get_settings.cache_clear()
    from fastapi.testclient import TestClient
    from app.main import app

    with TestClient(app) as unavailable:
        response = unavailable.post(
            "/v1/contributors",
            headers=auth_header,
            json={"run_id": RUN, "unit_id": UNIT, "external_id": "91001"},
        )
    get_settings.cache_clear()
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["available"] is False
    assert body["items"] == []
    assert body["anonymous_remainder"] is None
    assert body["coverage_reason"] == "unavailable"


def test_bot_account_type_is_preserved():
    from app.normalize import normalize_account_ref, normalize_contributor

    contributor = normalize_contributor({
        "id": 49699333,
        "login": "dependabot[bot]",
        "type": "Bot",
        "contributions": 4,
        "html_url": "https://github.com/apps/dependabot",
        "avatar_url": "https://avatars.githubusercontent.com/in/29110",
    })
    account = normalize_account_ref({
        "id": 49699333,
        "login": "dependabot[bot]",
        "type": "Bot",
        "html_url": "https://github.com/apps/dependabot",
        "avatar_url": "https://avatars.githubusercontent.com/in/29110",
    })
    assert contributor["account_type"] == "Bot"
    assert account["account_type"] == "Bot"


def test_account_profile_refresh_resolves_by_id(client, auth_header):
    response = client.post(
        "/v1/account",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "account_external_id": "92001"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["account_external_id"] == "92001"
    assert body["login"] == "garufi-labs"
    assert body["account_type"] == "Organization"


def test_account_profile_rejects_extra_contract_fields(client, auth_header):
    response = client.post(
        "/v1/account",
        headers=auth_header,
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "account_external_id": "92001",
            "login": "garufi-labs",
        },
    )
    assert response.status_code == 422, response.text
    assert response.json()["error"]["code"] == "invalid_request"


def test_account_repositories_reject_extra_contract_fields(client, auth_header):
    response = client.post(
        "/v1/account-repositories",
        headers=auth_header,
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "account_external_id": "92001",
            "page": 1,
            "per_page": 10,
            "source": "creator",
            "source_key": "creator:92001",
            "topic": "creator",
            "mode": "popular",
        },
    )
    assert response.status_code == 422, response.text
    assert response.json()["error"]["code"] == "invalid_request"


def test_account_repositories_include_unrelated_owner_repos(client, auth_header):
    response = client.post(
        "/v1/account-repositories",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "account_external_id": "92001", "page": 1, "per_page": 25},
    )
    assert response.status_code == 200, response.text
    names = [item["full_name"] for item in response.json()["items"]]
    assert "garufi-labs/webxr-starter" in names
    assert "garufi-labs/notes-app" in names
