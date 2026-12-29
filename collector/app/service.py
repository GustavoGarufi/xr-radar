from __future__ import annotations

from datetime import timedelta
from typing import Any

from app.clock import isoformat, utcnow
from app.compatibility import decode_github_file, extract_facts, mentioned_manifest, source_record
from app.config import Settings
from app.errors import CollectorError
from app.html_extract import extract_webxr_metadata
from app.normalize import (
    normalize_community_profile,
    normalize_contributor,
    normalize_issue,
    normalize_pull,
    normalize_release,
    normalize_repository,
    normalize_review,
)
from app.pacing import search_pacer
from app.schemas import (
    Quota,
    AccountRequest,
    AccountResponse,
    AccountRepositoriesRequest,
    AccountRepositoriesResponse,
    CommunityProfileRequest,
    CommunityProfileResponse,
    CompatibilityFact,
    CompatibilityRequest,
    CompatibilityResponse,
    CompatibilitySource,
    ReadmeRequest,
    ReadmeResponse,
    ContributorsRequest,
    ContributorsResponse,
    IssueListRequest,
    IssueListResponse,
    IssuesRequest,
    IssuesResponse,
    ForksRequest,
    ForksResponse,
    PullsRequest,
    PullsResponse,
    LanguagesRequest,
    LanguagesResponse,
    ReleasesRequest,
    ReleasesResponse,
    RepositoryRequest,
    RepositoryResponse,
    RejectedSearchRecord,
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
        if request.page * request.per_page > 1000:
            raise CollectorError(
                "invalid_request",
                "GitHub search returns at most 1,000 results.",
                status_code=422,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            )
        query, sort = build_search_query(request)
        self._pace_search()
        result = self.transport.search(query, request.page, request.per_page, sort, request.as_of)
        payload = result.payload if isinstance(result.payload, dict) else {}
        raw_items = payload.get("items") or []
        accepted: list[dict[str, Any]] = []
        rejected_rows: list[RejectedSearchRecord] = []
        rejected = 0
        for row in raw_items:
            try:
                record = normalize_repository(row)
            except (ValueError, TypeError, KeyError):
                rejected += 1
                rejected_rows.append(RejectedSearchRecord(reason="malformed"))
                continue
            reason = None
            if record["visibility"] != "public":
                reason = "private"
            elif record["fork"]:
                reason = "fork"
            elif record["archived"]:
                reason = "archived"
            if reason:
                rejected += 1
                rejected_rows.append(
                    RejectedSearchRecord(
                        external_id=record["external_id"],
                        full_name=record["full_name"],
                        owner=record["owner"],
                        name=record["name"],
                        description=record["description"],
                        topics=record["topics"],
                        reason=reason,
                    )
                )
                continue
            accepted.append(record)
        if request.mode == "new":
            accepted.sort(key=lambda item: item["created_at"], reverse=True)
        elif request.mode == "active":
            accepted.sort(key=lambda item: item["pushed_at"] or item["created_at"], reverse=True)
        total = payload.get("total_count")
        seen = request.page * request.per_page
        capped = bool(isinstance(total, int) and total > 1000) or (seen >= 1000 and bool(result.link_next))
        has_more = bool(result.link_next) and seen < 1000
        return SearchResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=request.as_of if self.settings.collector_mode == "fixture" else utcnow(),
            topic=request.topic,
            mode=request.mode,
            page=request.page,
            per_page=request.per_page,
            items=accepted,
            rejected=rejected_rows,
            rejected_count=rejected,
            incomplete_results=bool(payload.get("incomplete_results")),
            capped=capped,
            has_more=has_more,
            github_total_count=total if isinstance(total, int) else None,
            quota=Quota(resource="search", remaining=result.remaining, reset_at=result.reset_at),
            source=request.source,
            query=query,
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

    def languages(self, request: LanguagesRequest) -> LanguagesResponse:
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
        language_key = request.external_id if self.settings.collector_mode != "live" else record["full_name"]
        language_result = self.transport.languages(language_key)
        payload = language_result.payload if isinstance(language_result.payload, dict) else {}
        items = []
        for name, raw_bytes in payload.items():
            if not isinstance(name, str) or not name.strip():
                continue
            if isinstance(raw_bytes, bool) or not isinstance(raw_bytes, int) or raw_bytes < 0:
                continue
            items.append({"name": name.strip()[:100], "bytes": raw_bytes})
        items.sort(key=lambda item: (-item["bytes"], item["name"]))
        remaining = language_result.remaining if language_result.remaining is not None else repo_result.remaining
        reset_at = language_result.reset_at or repo_result.reset_at
        return LanguagesResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            items=items,
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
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
        accepted = []
        rejected = 0
        remaining = repo_result.remaining
        reset_at = repo_result.reset_at
        page = request.page
        pages_fetched = 0
        has_more = False
        while pages_fetched < request.max_pages:
            release_result = self.transport.releases(record["full_name"], page, request.per_page)
            remaining = release_result.remaining if release_result.remaining is not None else remaining
            reset_at = release_result.reset_at or reset_at
            raw_items = release_result.payload if isinstance(release_result.payload, list) else []
            for row in raw_items:
                try:
                    normalized = normalize_release(row)
                except (ValueError, TypeError, KeyError):
                    rejected += 1
                    continue
                if normalized is None:
                    continue
                accepted.append(normalized)
            pages_fetched += 1
            has_more = bool(release_result.link_next)
            if not has_more:
                break
            page += 1
        next_page = page if has_more else None
        return ReleasesResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            items=accepted[: request.per_page * request.max_pages],
            rejected_count=rejected,
            page=request.page,
            per_page=request.per_page,
            pages_fetched=pages_fetched,
            has_more=has_more,
            next_page=next_page,
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
        )

    def issues(self, request: IssuesRequest) -> IssuesResponse:
        record, _repo_result = self._public_repository(request.external_id, str(request.run_id), str(request.unit_id))
        issue_query = f"repo:{record['full_name']} is:issue is:open"
        bug_query = f"repo:{record['full_name']} is:issue is:open label:bug"
        self._pace_search()
        issue_result = self.transport.search_issues(issue_query)
        self._pace_search()
        bug_result = self.transport.search_issues(bug_query)
        open_issues = _search_total(issue_result.payload)
        open_bugs = _search_total(bug_result.payload)
        remaining_values = [value for value in (issue_result.remaining, bug_result.remaining) if value is not None]
        reset_values = [value for value in (issue_result.reset_at, bug_result.reset_at) if value is not None]
        return IssuesResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            open_issues=open_issues,
            open_bugs=open_bugs,
            quota=Quota(
                resource="search",
                remaining=min(remaining_values) if remaining_values else None,
                reset_at=max(reset_values) if reset_values else None,
            ),
        )

    def issue_list(self, request: IssueListRequest) -> IssueListResponse:
        record, repo_result = self._public_repository(request.external_id, str(request.run_id), str(request.unit_id))
        list_key = request.external_id if self.settings.collector_mode != "live" else record["full_name"]
        since = isoformat(request.since) if request.since else None
        items: list[dict[str, Any]] = []
        dropped = 0
        rejected = 0
        remaining = repo_result.remaining
        reset_at = repo_result.reset_at
        page = request.page
        pages_fetched = 0
        has_more = False
        newest = None
        while pages_fetched < request.max_pages:
            result = self.transport.list_issues(list_key, page, request.per_page, since)
            remaining = result.remaining if result.remaining is not None else remaining
            reset_at = result.reset_at or reset_at
            raw_items = result.payload if isinstance(result.payload, list) else []
            pages_fetched += 1
            for row in raw_items:
                if isinstance(row, dict) and row.get("pull_request"):
                    dropped += 1
                    continue
                try:
                    normalized = normalize_issue(row)
                except (ValueError, TypeError, KeyError):
                    rejected += 1
                    continue
                if normalized is None:
                    dropped += 1
                    continue
                items.append(normalized)
                updated = normalized["github_updated_at"]
                if newest is None or updated > newest:
                    newest = updated
            has_more = bool(result.link_next)
            if not has_more:
                break
            page += 1
        capped = has_more
        return IssueListResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            items=items,
            dropped_pull_requests=dropped,
            rejected_count=rejected,
            page=request.page,
            per_page=request.per_page,
            pages_fetched=pages_fetched,
            has_more=has_more,
            capped=capped,
            incomplete=capped or rejected > 0,
            next_page=(request.page + pages_fetched) if capped else None,
            since=request.since,
            newest_updated_at=newest,
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
        )

    def forks(self, request: ForksRequest) -> ForksResponse:
        record, repo_result = self._public_repository(request.external_id, str(request.run_id), str(request.unit_id))
        list_key = request.external_id if self.settings.collector_mode != "live" else record["full_name"]
        items: list[dict[str, Any]] = []
        rejected = 0
        remaining = repo_result.remaining
        reset_at = repo_result.reset_at
        page = request.page
        pages_fetched = 0
        has_more = False
        seen: set[str] = set()
        while pages_fetched < request.max_pages:
            result = self.transport.list_forks(list_key, page, request.per_page)
            remaining = result.remaining if result.remaining is not None else remaining
            reset_at = result.reset_at or reset_at
            raw_items = result.payload if isinstance(result.payload, list) else []
            pages_fetched += 1
            for row in raw_items:
                try:
                    normalized = normalize_repository(row)
                except (ValueError, TypeError, KeyError):
                    rejected += 1
                    continue
                if normalized["visibility"] != "public":
                    rejected += 1
                    continue
                if normalized["external_id"] in seen:
                    continue
                seen.add(normalized["external_id"])
                items.append({
                    "external_id": normalized["external_id"],
                    "full_name": normalized["full_name"],
                    "owner": normalized["owner"],
                    "owner_external_id": normalized["owner_external_id"],
                    "html_url": normalized["html_url"],
                    "description": normalized["description"],
                    "stars": normalized["stars"],
                    "forks": normalized["forks"],
                    "created_at": normalized["created_at"],
                    "pushed_at": normalized["pushed_at"],
                    "updated_at": normalized["updated_at"],
                    "archived": normalized["archived"],
                    "fork": normalized["fork"],
                    "visibility": normalized["visibility"],
                    "default_branch": normalized["default_branch"],
                    "parent_external_id": normalized.get("parent_external_id") or record["external_id"],
                    "parent_full_name": normalized.get("parent_full_name") or record["full_name"],
                    "source_external_id": normalized.get("source_external_id"),
                    "source_full_name": normalized.get("source_full_name"),
                })
            has_more = bool(result.link_next)
            if not has_more:
                break
            page += 1
        capped = has_more
        return ForksResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            items=items,
            rejected_count=rejected,
            page=request.page,
            per_page=request.per_page,
            pages_fetched=pages_fetched,
            has_more=has_more,
            capped=capped,
            incomplete=capped or rejected > 0,
            next_page=(request.page + pages_fetched) if capped else None,
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
        )

    def pulls(self, request: PullsRequest) -> PullsResponse:
        record, repo_result = self._public_repository(request.external_id, str(request.run_id), str(request.unit_id))
        list_key = request.external_id if self.settings.collector_mode != "live" else record["full_name"]
        known_merged = {str(value) for value in request.known_merged_ids}
        items: list[dict[str, Any]] = []
        rejected = 0
        remaining = repo_result.remaining
        reset_at = repo_result.reset_at
        page = request.page
        pages_fetched = 0
        has_more = False
        newest = None
        reached_since = False
        merged_by_fetched = 0
        reviews_sampled = 0
        while pages_fetched < request.max_pages:
            result = self.transport.list_pulls(list_key, page, request.per_page)
            remaining = result.remaining if result.remaining is not None else remaining
            reset_at = result.reset_at or reset_at
            raw_items = result.payload if isinstance(result.payload, list) else []
            pages_fetched += 1
            stop_page = False
            for row in raw_items:
                try:
                    normalized = normalize_pull(row)
                except (ValueError, TypeError, KeyError):
                    rejected += 1
                    continue
                updated = normalized["github_updated_at"]
                if request.since and updated < request.since:
                    reached_since = True
                    stop_page = True
                    continue
                if newest is None or updated > newest:
                    newest = updated
                if (
                    normalized["merged_at"] is not None
                    and normalized["external_id"] not in known_merged
                    and merged_by_fetched < request.merged_by_limit
                ):
                    detail = self.transport.pull(list_key, normalized["number"])
                    remaining = detail.remaining if detail.remaining is not None else remaining
                    reset_at = detail.reset_at or reset_at
                    try:
                        detailed = normalize_pull(detail.payload if isinstance(detail.payload, dict) else {})
                        normalized["merger"] = detailed["merger"]
                        if detailed["merged_at"] is not None:
                            normalized["merged_at"] = detailed["merged_at"]
                    except (ValueError, TypeError, KeyError):
                        rejected += 1
                    merged_by_fetched += 1
                reviews: list[dict[str, Any]] = []
                sampled = False
                if reviews_sampled < request.review_sample:
                    review_result = self.transport.pull_reviews(list_key, normalized["number"])
                    remaining = review_result.remaining if review_result.remaining is not None else remaining
                    reset_at = review_result.reset_at or reset_at
                    raw_reviews = review_result.payload if isinstance(review_result.payload, list) else []
                    for review_row in raw_reviews:
                        try:
                            reviews.append(normalize_review(review_row))
                        except (ValueError, TypeError, KeyError):
                            rejected += 1
                    sampled = True
                    reviews_sampled += 1
                normalized["reviews"] = reviews
                normalized["reviews_sampled"] = sampled
                items.append(normalized)
            has_more = bool(result.link_next) and not reached_since
            if stop_page or not result.link_next:
                has_more = False if reached_since or not result.link_next else has_more
                break
            page += 1
        capped = has_more and not reached_since
        return PullsResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            items=items,
            rejected_count=rejected,
            page=request.page,
            per_page=request.per_page,
            pages_fetched=pages_fetched,
            has_more=has_more,
            capped=capped,
            incomplete=capped or rejected > 0,
            next_page=(request.page + pages_fetched) if capped else None,
            since=request.since,
            newest_updated_at=newest,
            merged_by_fetched=merged_by_fetched,
            reviews_sampled=reviews_sampled,
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
        )

    def community_profile(self, request: CommunityProfileRequest) -> CommunityProfileResponse:
        record, repo_result = self._public_repository(request.external_id, str(request.run_id), str(request.unit_id))
        profile_key = request.external_id if self.settings.collector_mode != "live" else record["full_name"]
        remaining = repo_result.remaining
        reset_at = repo_result.reset_at
        try:
            result = self.transport.community_profile(profile_key)
        except CollectorError as exc:
            if exc.error_code == "not_found":
                return CommunityProfileResponse(
                    run_id=request.run_id,
                    unit_id=request.unit_id,
                    acquired_at=utcnow(),
                    external_id=record["external_id"],
                    full_name=record["full_name"],
                    available=False,
                    coverage_reason="unavailable",
                    health_percentage=None,
                    has_code_of_conduct=None,
                    has_contributing=None,
                    has_issue_template=None,
                    has_pull_request_template=None,
                    has_license=None,
                    has_readme=None,
                    quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
                )
            raise
        remaining = result.remaining if result.remaining is not None else remaining
        reset_at = result.reset_at or reset_at
        try:
            profile = normalize_community_profile(result.payload if isinstance(result.payload, dict) else {})
        except (ValueError, TypeError, KeyError) as exc:
            raise CollectorError(
                "upstream_unavailable",
                "GitHub returned a community profile that could not be normalized.",
                status_code=502,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            ) from exc
        return CommunityProfileResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            available=True,
            coverage_reason=None,
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
            **profile,
        )

    def readme(self, request: ReadmeRequest) -> ReadmeResponse:
        record, repo_result = self._public_repository(request.external_id, str(request.run_id), str(request.unit_id))
        file_key = request.external_id if self.settings.collector_mode != "live" else record["full_name"]
        remaining = repo_result.remaining
        reset_at = repo_result.reset_at
        path = "README.md"
        html_url = f"https://github.com/{record['full_name']}/blob/{record.get('default_branch') or 'main'}/README.md"
        markdown = None
        truncated = False
        encoding = None
        etag = None
        available = False
        try:
            readme_result = self.transport.readme(file_key)
            remaining = readme_result.remaining if readme_result.remaining is not None else remaining
            reset_at = readme_result.reset_at or reset_at
            payload = readme_result.payload if isinstance(readme_result.payload, dict) else {}
            encoding = payload.get("encoding") if isinstance(payload.get("encoding"), str) else None
            if isinstance(payload.get("path"), str) and payload["path"]:
                path = payload["path"]
            if isinstance(payload.get("html_url"), str) and payload["html_url"].startswith("https://github.com/"):
                html_url = payload["html_url"]
            decoded = decode_github_file(payload)
            if decoded is not None:
                available = True
                raw_size = payload.get("size")
                truncated = isinstance(raw_size, int) and raw_size > len(decoded.encode("utf-8"))
                markdown = decoded
        except CollectorError as exc:
            if exc.code != "not_found":
                raise

        return ReadmeResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            available=available,
            path=path if available else None,
            html_url=html_url,
            markdown=markdown,
            truncated=truncated,
            encoding=encoding,
            etag=etag,
            not_modified=False,
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
        )

    def compatibility(self, request: CompatibilityRequest) -> CompatibilityResponse:
        record, repo_result = self._public_repository(request.external_id, str(request.run_id), str(request.unit_id))
        file_key = request.external_id if self.settings.collector_mode != "live" else record["full_name"]
        remaining = repo_result.remaining
        reset_at = repo_result.reset_at
        request_count = 1
        sources: list[dict[str, str]] = []
        facts: list[dict[str, str]] = []
        observed_at = isoformat(utcnow())
        readme_text = None
        readme_path = "README.md"
        readme_url = f"https://github.com/{record['full_name']}/blob/{record.get('default_branch') or 'main'}/README.md"

        try:
            readme_result = self.transport.readme(file_key)
            request_count += 1
            remaining = readme_result.remaining if readme_result.remaining is not None else remaining
            reset_at = readme_result.reset_at or reset_at
            payload = readme_result.payload if isinstance(readme_result.payload, dict) else {}
            readme_text = decode_github_file(payload)
            if isinstance(payload.get("path"), str) and payload["path"]:
                readme_path = payload["path"]
            if isinstance(payload.get("html_url"), str) and payload["html_url"].startswith("https://github.com/"):
                readme_url = payload["html_url"]
        except CollectorError as exc:
            if exc.code != "not_found":
                raise
            request_count += 1

        if readme_text:
            sources.append(source_record(readme_path, readme_url, readme_text, observed_at))
            facts.extend(extract_facts(readme_text, readme_path, readme_url, observed_at))

        manifest_path = mentioned_manifest(readme_text or "")
        if manifest_path is None and not readme_text:
            manifest_path = "package.json"
        if manifest_path and request_count < 3:
            try:
                contents_result = self.transport.contents(file_key, manifest_path)
                request_count += 1
                remaining = contents_result.remaining if contents_result.remaining is not None else remaining
                reset_at = contents_result.reset_at or reset_at
                payload = contents_result.payload if isinstance(contents_result.payload, dict) else {}
                manifest_text = decode_github_file(payload)
                manifest_url = (
                    payload.get("html_url")
                    if isinstance(payload.get("html_url"), str) and str(payload.get("html_url")).startswith("https://github.com/")
                    else f"https://github.com/{record['full_name']}/blob/{record.get('default_branch') or 'main'}/{manifest_path}"
                )
                stored_path = payload.get("path") if isinstance(payload.get("path"), str) and payload.get("path") else manifest_path
                if manifest_text:
                    sources.append(source_record(stored_path, manifest_url, manifest_text, observed_at))
                    facts.extend(extract_facts(manifest_text, stored_path, manifest_url, observed_at))
            except CollectorError as exc:
                if exc.code != "not_found":
                    raise
                request_count += 1

        unique_facts: list[dict[str, str]] = []
        seen: set[tuple[str, str, str]] = set()
        for fact in facts:
            key = (fact["fact_kind"], fact["normalized_value"], fact["source_path"])
            if key in seen:
                continue
            seen.add(key)
            unique_facts.append(fact)

        coverage_reason = None
        if not readme_text and not unique_facts:
            coverage_reason = "readme_missing"
        elif not unique_facts:
            coverage_reason = "not_documented"

        return CompatibilityResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            available=True,
            coverage_reason=coverage_reason,
            sources=[CompatibilitySource(**row) for row in sources],
            facts=[CompatibilityFact(**row) for row in unique_facts],
            request_count=min(request_count, 3),
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
        )

    def contributors(self, request: ContributorsRequest) -> ContributorsResponse:
        record, repo_result = self._public_repository(request.external_id, str(request.run_id), str(request.unit_id))
        contributor_key = request.external_id if self.settings.collector_mode != "live" else record["full_name"]
        items: list[dict[str, Any]] = []
        anonymous_remainder = 0
        available = True
        coverage_reason = None
        incomplete = False
        has_more = False
        remaining = repo_result.remaining
        reset_at = repo_result.reset_at
        page = 1
        while page <= request.max_pages:
            result = self.transport.contributors(contributor_key, page, request.per_page)
            remaining = result.remaining if result.remaining is not None else remaining
            reset_at = result.reset_at or reset_at
            if result.status_code == 202:
                available = False
                coverage_reason = "github_computing"
                items = []
                anonymous_remainder = None
                break
            if result.status_code == 204:
                available = True
                coverage_reason = "empty_repository"
                items = []
                anonymous_remainder = None
                break
            raw_items = result.payload if isinstance(result.payload, list) else None
            if raw_items is None:
                available = False
                coverage_reason = "unavailable"
                items = []
                anonymous_remainder = None
                break
            for row in raw_items:
                try:
                    normalized = normalize_contributor(row)
                except (ValueError, TypeError, KeyError):
                    incomplete = True
                    continue
                if normalized is None:
                    continue
                if normalized["anonymous"]:
                    anonymous_remainder += int(normalized["contributions"])
                    continue
                items.append(
                    {
                        "account_external_id": normalized["account_external_id"],
                        "login": normalized["login"],
                        "account_type": normalized["account_type"],
                        "html_url": normalized["html_url"],
                        "avatar_url": normalized["avatar_url"],
                        "contributions": normalized["contributions"],
                    }
                )
            has_more = bool(result.link_next)
            if not has_more:
                break
            page += 1
        if available and has_more:
            incomplete = True
            coverage_reason = coverage_reason or "page_cap"
        if available and coverage_reason is None and items == [] and (anonymous_remainder or 0) == 0:
            coverage_reason = "empty_list"
            anonymous_remainder = None
        if not available:
            anonymous_remainder = None
            items = []
        return ContributorsResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            external_id=record["external_id"],
            full_name=record["full_name"],
            items=items,
            anonymous_remainder=anonymous_remainder if available and coverage_reason not in {"empty_repository", "empty_list"} else None,
            available=available,
            coverage_reason=coverage_reason,
            incomplete=incomplete,
            has_more=has_more,
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
        )

    def account(self, request: AccountRequest) -> AccountResponse:
        account_result = self.transport.account(request.account_external_id)
        payload = account_result.payload if isinstance(account_result.payload, dict) else {}
        login = payload.get("login")
        account_id = payload.get("id")
        if not login or str(account_id) != request.account_external_id:
            raise CollectorError(
                "identity_mismatch" if account_id and str(account_id) != request.account_external_id else "upstream_unavailable",
                "GitHub returned an account that could not be normalized.",
                status_code=409 if account_id and str(account_id) != request.account_external_id else 502,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            )
        account_type = payload.get("type") if payload.get("type") in {"User", "Organization", "Bot"} else None
        html_url = payload.get("html_url") if isinstance(payload.get("html_url"), str) else None
        avatar_url = payload.get("avatar_url") if isinstance(payload.get("avatar_url"), str) else None
        return AccountResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            account_external_id=request.account_external_id,
            login=str(login),
            account_type=account_type,
            html_url=html_url,
            avatar_url=avatar_url,
            quota=Quota(resource="core", remaining=account_result.remaining, reset_at=account_result.reset_at),
        )

    def account_repositories(self, request: AccountRepositoriesRequest) -> AccountRepositoriesResponse:
        account_result = self.transport.account(request.account_external_id)
        payload = account_result.payload if isinstance(account_result.payload, dict) else {}
        login = payload.get("login")
        account_id = payload.get("id")
        if not login or str(account_id) != request.account_external_id:
            raise CollectorError(
                "identity_mismatch" if account_id and str(account_id) != request.account_external_id else "upstream_unavailable",
                "GitHub returned an account that could not be normalized.",
                status_code=409 if account_id and str(account_id) != request.account_external_id else 502,
                retryable=False,
                run_id=str(request.run_id),
                unit_id=str(request.unit_id),
            )
        account_type = payload.get("type") if payload.get("type") in {"User", "Organization", "Bot"} else None
        repos_result = self.transport.account_repositories(str(login), request.page, request.per_page)
        raw_items = repos_result.payload if isinstance(repos_result.payload, list) else []
        accepted: list[dict[str, Any]] = []
        rejected_rows: list[RejectedSearchRecord] = []
        rejected = 0
        for row in raw_items:
            try:
                record = normalize_repository(row)
            except (ValueError, TypeError, KeyError):
                rejected += 1
                rejected_rows.append(RejectedSearchRecord(reason="malformed"))
                continue
            reason = None
            if record["visibility"] != "public":
                reason = "private"
            elif record["fork"]:
                reason = "fork"
            elif record["archived"]:
                reason = "archived"
            if reason:
                rejected += 1
                rejected_rows.append(
                    RejectedSearchRecord(
                        external_id=record["external_id"],
                        full_name=record["full_name"],
                        owner=record["owner"],
                        name=record["name"],
                        description=record["description"],
                        topics=record["topics"],
                        reason=reason,
                    )
                )
                continue
            accepted.append(record)
        remaining = repos_result.remaining if repos_result.remaining is not None else account_result.remaining
        reset_at = repos_result.reset_at or account_result.reset_at
        return AccountRepositoriesResponse(
            run_id=request.run_id,
            unit_id=request.unit_id,
            acquired_at=utcnow(),
            account_external_id=request.account_external_id,
            login=str(login),
            account_type=account_type,
            items=accepted,
            rejected=rejected_rows,
            rejected_count=rejected,
            has_more=bool(repos_result.link_next),
            quota=Quota(resource="core", remaining=remaining, reset_at=reset_at),
        )

    def _public_repository(self, external_id: str, run_id: str, unit_id: str) -> tuple[dict[str, Any], Any]:
        repo_result = self.transport.repository(external_id)
        try:
            record = normalize_repository(repo_result.payload)
        except (ValueError, TypeError, KeyError) as exc:
            raise CollectorError(
                "upstream_unavailable",
                "GitHub returned a repository that could not be normalized.",
                status_code=502,
                retryable=False,
                run_id=run_id,
                unit_id=unit_id,
            ) from exc
        if record["external_id"] != external_id:
            raise CollectorError(
                "identity_mismatch",
                "GitHub returned a different repository identity.",
                status_code=409,
                retryable=False,
                run_id=run_id,
                unit_id=unit_id,
            )
        if record["visibility"] != "public":
            raise CollectorError(
                "private_repository",
                "GitHub reported that this repository is not public.",
                status_code=403,
                retryable=False,
                run_id=run_id,
                unit_id=unit_id,
            )
        return record, repo_result

    def _pace_search(self) -> None:
        if self.settings.collector_mode == "live" or self.settings.search_pace_enabled:
            search_pacer().wait()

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


def _search_total(payload: Any) -> int | None:
    if not isinstance(payload, dict):
        raise CollectorError("invalid_contract", "GitHub issue search returned a malformed payload.", status_code=502, retryable=False)
    if payload.get("incomplete_results"):
        raise CollectorError("upstream_unavailable", "GitHub issue search returned incomplete results.", status_code=502, retryable=True)
    total = payload.get("total_count")
    if total is None:
        return None
    if isinstance(total, bool) or not isinstance(total, int) or total < 0:
        raise CollectorError("invalid_contract", "GitHub issue search returned an invalid count.", status_code=502, retryable=False)
    return total


def build_search_query(request: SearchRequest) -> tuple[str, str | None]:
    as_of = request.as_of.date()
    sort = None
    if request.mode == "new":
        sort = None
    elif request.mode == "active":
        sort = "updated"
    else:
        sort = "stars"

    if request.query:
        query = request.query.strip()
        for required in ("is:public", "fork:false", "archived:false"):
            if required not in query.split():
                query = f"{query} {required}"
        return query, sort

    parts = [f"topic:{request.topic}", "is:public", "fork:false", "archived:false"]
    if request.range_start and request.range_end:
        parts.append(f"created:{request.range_start}..{request.range_end}")
    elif request.mode == "new":
        start = as_of - timedelta(days=request.created_within_days)
        parts.append(f"created:>={start.isoformat()}")
    elif request.mode == "active":
        start = as_of - timedelta(days=request.pushed_within_days)
        parts.append(f"pushed:>={start.isoformat()}")
    return " ".join(parts), sort
