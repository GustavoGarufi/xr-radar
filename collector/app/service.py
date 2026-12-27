from __future__ import annotations

from datetime import timedelta
from typing import Any

from app.clock import isoformat, utcnow
from app.config import Settings
from app.errors import CollectorError
from app.html_extract import extract_webxr_metadata
from app.normalize import normalize_release, normalize_repository
from app.schemas import (
    Quota,
    ReleasesRequest,
    ReleasesResponse,
    RepositoryRequest,
    RepositoryResponse,
    SearchRequest,
    SearchResponse,
    WebxrRequest,
    WebxrResponse,
)
from app.upstream import FixtureTransport, LiveTransport, get_transport


class CollectorService:
    def __init__(self, settings: Settings) -> None:
        self.settings = settings
        self.transport: FixtureTransport | LiveTransport = get_transport(settings)

    def search(self, request: SearchRequest) -> SearchResponse:
        query, sort = build_search_query(request)
        result = self.transport.search(query, request.page, request.per_page, sort, request.as_of)
        payload = result.payload if isinstance(result.payload, dict) else {}
        raw_items = payload.get("items") or []
        accepted: list[dict[str, Any]] = []
        rejected = 0
        for row in raw_items:
            try:
                record = normalize_repository(row)
            except (ValueError, TypeError, KeyError):
                rejected += 1
                continue
            if record["visibility"] != "public" or record["fork"] or record["archived"]:
                rejected += 1
                continue
            accepted.append(record)
        if request.mode == "new":
            accepted.sort(key=lambda item: item["created_at"], reverse=True)
        elif request.mode == "active":
            accepted.sort(key=lambda item: item["pushed_at"] or item["created_at"], reverse=True)
        capped = request.page >= 2 and result.link_next
        has_more = result.link_next and request.page < 2
        return SearchResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=request.as_of if self.settings.collector_mode == "fixture" else utcnow(),
            topic=request.topic,
            mode=request.mode,
            page=request.page,
            per_page=request.per_page,
            items=accepted,
            rejected_count=rejected,
            incomplete_results=bool(payload.get("incomplete_results")),
            capped=capped or (request.page >= 2 and bool(payload.get("total_count", 0) > request.page * request.per_page)),
            has_more=has_more,
            github_total_count=payload.get("total_count"),
            quota=Quota(resource="search", remaining=result.remaining, reset_at=result.reset_at),
        )

    def repository(self, request: RepositoryRequest) -> RepositoryResponse:
        result = self.transport.repository(request.external_id)
        try:
            record = normalize_repository(result.payload)
        except (ValueError, TypeError, KeyError) as exc:
            raise CollectorError(
                "upstream_unavailable",
                "GitHub returned a repository that could not be normalized.",
                status_code=502,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            ) from exc
        if record["external_id"] != request.external_id:
            raise CollectorError(
                "identity_mismatch",
                "GitHub returned a different repository identity.",
                status_code=409,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            )
        if record["visibility"] != "public":
            raise CollectorError(
                "private_repository",
                "GitHub reported that this repository is not public.",
                status_code=403,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            )
        return RepositoryResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            repository=record,
            quota=Quota(resource="core", remaining=result.remaining, reset_at=result.reset_at),
        )

    def releases(self, request: ReleasesRequest) -> ReleasesResponse:
        repo_result = self.transport.repository(request.external_id)
        try:
            record = normalize_repository(repo_result.payload)
        except (ValueError, TypeError, KeyError) as exc:
            raise CollectorError(
                "upstream_unavailable",
                "GitHub returned a repository that could not be normalized.",
                status_code=502,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            ) from exc
        if record["external_id"] != request.external_id:
            raise CollectorError(
                "identity_mismatch",
                "GitHub returned a different repository identity.",
                status_code=409,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            )
        if record["visibility"] != "public":
            raise CollectorError(
                "private_repository",
                "GitHub reported that this repository is not public.",
                status_code=403,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            )
        release_result = self.transport.releases(record["full_name"], request.per_page)
        raw_items = release_result.payload if isinstance(release_result.payload, list) else []
        accepted = []
        rejected = 0
        for row in raw_items:
            try:
                normalized = normalize_release(row)
            except (ValueError, TypeError, KeyError):
                rejected += 1
                continue
            if normalized is None:
                continue
            accepted.append(normalized)
        return ReleasesResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            items=accepted[: request.per_page],
            rejected_count=rejected,
            has_more=release_result.link_next,
            quota=Quota(resource="core", remaining=release_result.remaining, reset_at=release_result.reset_at),
        )

    def webxr(self, request: WebxrRequest) -> WebxrResponse:
        html = self.transport.webxr_html()
        try:
            metadata = extract_webxr_metadata(html, self.settings.webxr_source_url)
        except CollectorError as exc:
            exc.run_id = str(request.run_id)
            exc.unit_id = str(request.unit_id)
            raise
        return WebxrResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            **metadata,
        )


def build_search_query(request: SearchRequest) -> tuple[str, str | None]:
    as_of = request.as_of.date()
    parts = [f"topic:{request.topic}", "is:public", "fork:false", "archived:false"]
    sort = None
    if request.mode == "new":
        start = as_of - timedelta(days=request.created_within_days)
        parts.append(f"created:>={start.isoformat()}")
    elif request.mode == "active":
        start = as_of - timedelta(days=request.pushed_within_days)
        parts.append(f"pushed:>={start.isoformat()}")
        sort = "updated"
    else:
        sort = "stars"
    return " ".join(parts), sort
