from app.config import get_settings

RUN = "11111111-1111-4111-8111-111111111111"
UNIT = "22222222-2222-4222-8222-222222222222"


def test_compatibility_extracts_documented_readme_and_manifest_facts(client, auth_header):
    response = client.post(
        "/v1/compatibility",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91001"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["available"] is True
    assert body["coverage_reason"] is None
    assert 1 <= body["request_count"] <= 3
    assert body["quota"]["resource"] == "core"
    kinds = {(row["fact_kind"], row["normalized_value"]) for row in body["facts"]}
    assert ("runtime", "webxr") in kinds
    assert ("engine", "threejs") in kinds
    assert ("device", "meta-quest") in kinds
    for fact in body["facts"]:
        assert fact["source_path"]
        assert fact["source_url"].startswith("https://github.com/")
        assert fact["excerpt"]
        assert fact["observed_at"]
    paths = {row["path"] for row in body["sources"]}
    assert "README.md" in paths
    assert "package.json" in paths


def test_compatibility_contents_404_is_not_documented_here(client, auth_header, monkeypatch):
    monkeypatch.setenv("FIXTURE_SCENARIO", "default")
    get_settings.cache_clear()
    response = client.post(
        "/v1/compatibility",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91002"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["available"] is True
    assert ("engine", "unity") in {(row["fact_kind"], row["normalized_value"]) for row in body["facts"]}
    assert all(row["source_path"] for row in body["facts"])
    assert "Cargo.toml" not in {row["path"] for row in body["sources"]}
    assert body["request_count"] == 3


def test_compatibility_missing_readme_is_not_incompatible(client, auth_header):
    response = client.post(
        "/v1/compatibility",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91003"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["available"] is True
    assert body["facts"] == []
    assert body["coverage_reason"] in {"readme_missing", "not_documented"}
    assert "incompatible" not in (body["coverage_reason"] or "")
    assert body["request_count"] <= 3
