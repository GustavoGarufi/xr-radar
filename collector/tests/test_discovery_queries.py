from uuid import uuid4

from app.schemas import SearchRequest
from app.service import build_search_query

RUN = str(uuid4())
UNIT = str(uuid4())


def _request(**overrides):
    payload = {
        "run_id": RUN,
        "unit_id": UNIT,
        "as_of": "2026-12-20T12:00:00Z",
        "topic": "webxr",
        "mode": "popular",
        "page": 1,
        "per_page": 10,
    }
    payload.update(overrides)
    return SearchRequest.model_validate(payload)


def test_topic_query_builder_keeps_public_non_fork_filters():
    query, sort = build_search_query(_request(mode="new", created_within_days=14))
    assert query == "topic:webxr is:public fork:false archived:false created:>=2026-12-06"
    assert sort is None

    active, active_sort = build_search_query(_request(mode="active", pushed_within_days=30))
    assert "pushed:>=2026-11-20" in active
    assert active_sort == "updated"


def test_keyword_technology_and_partition_queries_use_supplied_query():
    keyword, sort = build_search_query(
        _request(topic="keyword", source="keyword", query="webxr in:name,description")
    )
    assert keyword.startswith("webxr in:name,description")
    assert "is:public" in keyword
    assert "fork:false" in keyword
    assert sort == "stars"

    technology, _ = build_search_query(
        _request(topic="technology", source="technology", query='"unity xr" in:name,description')
    )
    assert '"unity xr"' in technology

    partitioned, _ = build_search_query(
        _request(
            topic="webxr",
            source="date_partition",
            query="topic:webxr is:public fork:false archived:false",
            range_start="2024-01-01",
            range_end="2024-12-31",
        )
    )
    assert "topic:webxr" in partitioned


def test_search_rejects_pages_past_the_thousand_result_cap(client, auth_header):
    response = client.post(
        "/v1/search",
        headers=auth_header,
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "as_of": "2026-12-20T12:00:00Z",
            "topic": "webxr",
            "mode": "popular",
            "page": 41,
            "per_page": 25,
        },
    )
    assert response.status_code == 422


def test_keyword_search_finds_untagged_webxr_fixture(client, auth_header):
    response = client.post(
        "/v1/search",
        headers=auth_header,
        json={
            "run_id": RUN,
            "unit_id": UNIT,
            "as_of": "2026-12-20T12:00:00Z",
            "topic": "untagged",
            "mode": "popular",
            "page": 1,
            "per_page": 10,
            "source": "untagged",
            "query": "webxr in:name,description -topic:webxr",
        },
    )
    assert response.status_code == 200, response.text
    body = response.json()
    ids = [item["external_id"] for item in body["items"]]
    assert "91016" in ids
    assert "91001" not in ids
    assert body["source"] == "untagged"
    assert "webxr" in body["query"]


def test_search_returns_rejection_reasons_for_fork_archived_and_private(client, auth_header):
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
            "per_page": 25,
        },
    )
    assert response.status_code == 200, response.text
    body = response.json()
    reasons = {row["external_id"]: row["reason"] for row in body["rejected"] if row.get("external_id")}
    assert reasons.get("91010") == "fork"
    assert body["rejected_count"] >= 1
    ids = [item["external_id"] for item in body["items"]]
    assert "91010" not in ids
    assert "91012" not in ids
