from uuid import uuid4

RUN = str(uuid4())
UNIT = str(uuid4())


def test_issue_list_drops_pull_requests_and_keeps_github_labels(client, auth_header):
    response = client.post(
        "/v1/issue-list",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91001"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["full_name"] == "garufi-labs/webxr-starter"
    assert body["quota"]["resource"] == "core"
    assert body["dropped_pull_requests"] == 1
    ids = [item["external_id"] for item in body["items"]]
    numbers = [item["number"] for item in body["items"]]
    assert "501001" in ids
    assert "501002" in ids
    assert "601001" not in ids
    assert 14 not in numbers
    labels = {label for item in body["items"] for label in item["labels"]}
    assert "good first issue" in labels
    assert "help wanted" in labels
    reporter = next(item["reporter"] for item in body["items"] if item["external_id"] == "501001")
    closer = next(item["closer"] for item in body["items"] if item["external_id"] == "501002")
    assert reporter["account_external_id"] == "93011"
    assert closer["account_external_id"] == "92001"


def test_issue_list_resolves_renamed_repository_by_id(client, auth_header):
    response = client.post(
        "/v1/issue-list",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91009"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["full_name"] == "signal-yard/xr-hud"
    assert body["items"][0]["html_url"].startswith("https://github.com/signal-yard/xr-hud/issues/")


def test_issue_list_accepts_continuation_pages_beyond_twenty(client, auth_header):
    response = client.post(
        "/v1/issue-list",
        headers=auth_header,
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "external_id": "91001",
            "page": 21,
            "per_page": 1,
            "max_pages": 1,
        },
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["page"] == 21
    assert body["items"] == []
    assert body["capped"] is False


def test_issue_list_page_cap_is_honest(client, auth_header):
    response = client.post(
        "/v1/issue-list",
        headers=auth_header,
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "external_id": "91001",
            "page": 1,
            "per_page": 1,
            "max_pages": 1,
        },
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["capped"] is True
    assert body["incomplete"] is True
    assert body["has_more"] is True
    assert body["next_page"] == 2
    assert len(body["items"]) == 1


def test_pulls_fetch_merged_by_and_sample_reviews(client, auth_header):
    response = client.post(
        "/v1/pulls",
        headers=auth_header,
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "external_id": "91001",
            "known_merged_ids": [],
            "merged_by_limit": 3,
            "review_sample": 2,
        },
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["quota"]["resource"] == "core"
    merged = next(item for item in body["items"] if item["external_id"] == "701002")
    opened = next(item for item in body["items"] if item["external_id"] == "701001")
    assert merged["author"]["account_external_id"] == "93015"
    assert merged["merger"]["account_external_id"] == "93016"
    assert opened["author"]["account_external_id"] == "93013"
    assert opened["merger"] is None
    assert body["merged_by_fetched"] == 1
    assert body["reviews_sampled"] == 2
    assert any(review["reviewer"]["account_external_id"] == "93017" for review in opened["reviews"])


def test_pulls_skip_merged_by_when_already_known(client, auth_header):
    response = client.post(
        "/v1/pulls",
        headers=auth_header,
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "external_id": "91001",
            "known_merged_ids": ["701002"],
            "merged_by_limit": 3,
            "review_sample": 0,
        },
    )
    assert response.status_code == 200, response.text
    body = response.json()
    merged = next(item for item in body["items"] if item["external_id"] == "701002")
    assert body["merged_by_fetched"] == 0
    assert merged["merger"] is None
    assert body["reviews_sampled"] == 0


def test_community_profile_lists_files_separately(client, auth_header):
    response = client.post(
        "/v1/community-profile",
        headers=auth_header,
        json={"run_id": RUN, "unit_id": UNIT, "external_id": "91001"},
    )
    assert response.status_code == 200, response.text
    body = response.json()
    assert body["available"] is True
    assert body["health_percentage"] == 57
    assert body["has_readme"] is True
    assert body["has_license"] is True
    assert body["has_contributing"] is True
    assert body["has_code_of_conduct"] is False
    assert body["quota"]["resource"] == "core"
