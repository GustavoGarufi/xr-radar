from __future__ import annotations

import json
from datetime import UTC, datetime, timedelta
from pathlib import Path
from typing import Any
from urllib.parse import urlparse

import httpx

from app.clock import isoformat, utcnow
from app.config import Settings
from app.errors import CollectorError


class UpstreamResult:
    def __init__(
        self,
        payload: Any,
        *,
        remaining: int | None,
        reset_at: datetime | None,
        link_next: bool = False,
        status_code: int = 200,
    ) -> None:
        self.payload = payload
        self.remaining = remaining
        self.reset_at = reset_at
        self.link_next = link_next
        self.status_code = status_code


class FixtureTransport:
    def __init__(self, settings: Settings) -> None:
        self.settings = settings
        self.root = Path(settings.fixtures_dir)

    def search(self, query: str, page: int, per_page: int, sort: str | None, as_of: datetime | None = None) -> UpstreamResult:
        self._maybe_fail("search")
        catalog = self._catalog(as_of)
        items = [item for item in catalog if _fixture_matches(item, query)]
        if sort == "stars":
            items.sort(key=lambda item: item.get("stargazers_count") or 0, reverse=True)
        elif sort == "updated":
            items.sort(key=lambda item: item.get("updated_at") or "", reverse=True)
        start = (page - 1) * per_page
        page_items = items[start : start + per_page]
        incomplete = self.settings.fixture_scenario == "incomplete"
        if incomplete:
            payload = json.loads((self.root / "github-search-incomplete.json").read_text())
            return UpstreamResult(payload, remaining=8, reset_at=utcnow() + timedelta(minutes=1))
        payload = {
            "total_count": len(items),
            "incomplete_results": False,
            "items": page_items,
        }
        return UpstreamResult(
            payload,
            remaining=9,
            reset_at=utcnow() + timedelta(minutes=1),
            link_next=start + per_page < len(items),
        )

    def repository(self, external_id: str) -> UpstreamResult:
        self._maybe_fail()
        if self.settings.fixture_scenario == "not_found" or external_id == "91999":
            raise CollectorError("not_found", "GitHub did not return this repository.", status_code=404, retryable=False)
        repos = {str(item["id"]): item for item in self._all_repositories()}
        payload = repos.get(external_id)
        if payload is None:
            raise CollectorError("not_found", "GitHub did not return this repository.", status_code=404, retryable=False)
        payload = dict(payload)
        if self.settings.fixture_scenario == "private" or payload.get("visibility") == "private":
            payload["private"] = True
            payload["visibility"] = "private"
        payload = self._apply_rename(payload)
        return UpstreamResult(payload, remaining=4990, reset_at=utcnow() + timedelta(hours=1))

    def languages(self, external_id: str) -> UpstreamResult:
        self._maybe_fail()
        payload = json.loads((self.root / "github-languages.json").read_text())
        return UpstreamResult(payload.get(str(external_id), {}), remaining=4988, reset_at=utcnow() + timedelta(hours=1))

    def releases(self, full_name: str, page: int, per_page: int) -> UpstreamResult:
        self._maybe_fail()
        releases = json.loads((self.root / "github-releases.json").read_text())
        if full_name not in {"orbitkit/webxr-engine", "signal-yard/xr-hud", "northline/xr-hud"}:
            releases = []
        start = (page - 1) * per_page
        page_rows = releases[start : start + per_page]
        return UpstreamResult(
            page_rows,
            remaining=4989,
            reset_at=utcnow() + timedelta(hours=1),
            link_next=start + per_page < len(releases),
        )

    def webxr_html(self) -> str:
        name = "webxr-changed.html" if self.settings.fixture_scenario == "webxr_changed" else self.settings.webxr_fixture
        return (self.root / name).read_text(encoding="utf-8")

    def contributors(self, external_id: str, page: int, per_page: int) -> UpstreamResult:
        self._maybe_fail()
        if self.settings.fixture_scenario == "contributors_unavailable":
            return UpstreamResult({"unavailable": True}, remaining=4987, reset_at=utcnow() + timedelta(hours=1), status_code=200)
        if self.settings.fixture_scenario == "contributors_computing":
            return UpstreamResult([], remaining=4987, reset_at=utcnow() + timedelta(hours=1), status_code=202)
        catalog = json.loads((self.root / "github-contributors.json").read_text())
        rows = catalog.get(str(external_id), [])
        if rows == [] and str(external_id) == "91014":
            return UpstreamResult([], remaining=4987, reset_at=utcnow() + timedelta(hours=1), status_code=204)
        start = (page - 1) * per_page
        page_rows = rows[start : start + per_page]
        return UpstreamResult(
            page_rows,
            remaining=4987,
            reset_at=utcnow() + timedelta(hours=1),
            link_next=start + per_page < len(rows),
        )

    def account(self, account_external_id: str) -> UpstreamResult:
        self._maybe_fail()
        for item in self._all_repositories():
            owner = item.get("owner") if isinstance(item.get("owner"), dict) else {}
            if str(owner.get("id") or "") == str(account_external_id):
                return UpstreamResult(owner, remaining=4986, reset_at=utcnow() + timedelta(hours=1))
        contributors = json.loads((self.root / "github-contributors.json").read_text())
        for rows in contributors.values():
            for row in rows:
                if str(row.get("id") or "") == str(account_external_id):
                    return UpstreamResult(row, remaining=4986, reset_at=utcnow() + timedelta(hours=1))
        raise CollectorError("not_found", "GitHub did not return this account.", status_code=404, retryable=False)

    def account_repositories(self, login: str, page: int, per_page: int) -> UpstreamResult:
        self._maybe_fail()
        items = [item for item in self._all_repositories() if (item.get("owner") or {}).get("login") == login]
        start = (page - 1) * per_page
        page_items = items[start : start + per_page]
        return UpstreamResult(
            page_items,
            remaining=4985,
            reset_at=utcnow() + timedelta(hours=1),
            link_next=start + per_page < len(items),
        )

    def list_issues(self, external_id: str, page: int, per_page: int, since: str | None) -> UpstreamResult:
        self._maybe_fail()
        catalog = json.loads((self.root / "github-issue-lists.json").read_text())
        rows = list(catalog.get(str(external_id), []))
        if since:
            rows = [row for row in rows if str(row.get("updated_at") or "") >= since]
        rows.sort(key=lambda row: str(row.get("updated_at") or ""))
        start = (page - 1) * per_page
        page_rows = rows[start : start + per_page]
        return UpstreamResult(
            page_rows,
            remaining=4984,
            reset_at=utcnow() + timedelta(hours=1),
            link_next=start + per_page < len(rows),
        )

    def list_forks(self, external_id: str, page: int, per_page: int) -> UpstreamResult:
        self._maybe_fail()
        path = self.root / "github-forks.json"
        catalog = json.loads(path.read_text()) if path.exists() else {}
        rows = list(catalog.get(str(external_id), []))
        start = (page - 1) * per_page
        page_rows = rows[start : start + per_page]
        return UpstreamResult(
            page_rows,
            remaining=4979,
            reset_at=utcnow() + timedelta(hours=1),
            link_next=start + per_page < len(rows),
        )

    def list_pulls(self, external_id: str, page: int, per_page: int) -> UpstreamResult:
        self._maybe_fail()
        catalog = json.loads((self.root / "github-pulls.json").read_text())
        rows = list(catalog.get(str(external_id), []))
        rows.sort(key=lambda row: str(row.get("updated_at") or ""), reverse=True)
        start = (page - 1) * per_page
        page_rows = rows[start : start + per_page]
        return UpstreamResult(
            page_rows,
            remaining=4983,
            reset_at=utcnow() + timedelta(hours=1),
            link_next=start + per_page < len(rows),
        )

    def pull(self, external_id: str, number: int) -> UpstreamResult:
        self._maybe_fail()
        details = json.loads((self.root / "github-pull-details.json").read_text())
        payload = details.get(f"{external_id}:{number}")
        if payload is None:
            catalog = json.loads((self.root / "github-pulls.json").read_text())
            for row in catalog.get(str(external_id), []):
                if int(row.get("number") or 0) == number:
                    payload = dict(row)
                    break
        if payload is None:
            raise CollectorError("not_found", "GitHub did not return this pull request.", status_code=404, retryable=False)
        return UpstreamResult(payload, remaining=4982, reset_at=utcnow() + timedelta(hours=1))

    def pull_reviews(self, external_id: str, number: int) -> UpstreamResult:
        self._maybe_fail()
        catalog = json.loads((self.root / "github-pull-reviews.json").read_text())
        rows = catalog.get(f"{external_id}:{number}", [])
        return UpstreamResult(rows, remaining=4981, reset_at=utcnow() + timedelta(hours=1), link_next=False)

    def community_profile(self, external_id: str) -> UpstreamResult:
        self._maybe_fail()
        catalog = json.loads((self.root / "github-community.json").read_text())
        payload = catalog.get(str(external_id))
        if payload is None:
            raise CollectorError("not_found", "GitHub did not return this community profile.", status_code=404, retryable=False)
        return UpstreamResult(payload, remaining=4980, reset_at=utcnow() + timedelta(hours=1))

    def readme(self, external_id: str) -> UpstreamResult:
        self._maybe_fail()
        catalog = json.loads((self.root / "github-readmes.json").read_text())
        payload = catalog.get(str(external_id))
        if payload is None:
            raise CollectorError("not_found", "GitHub did not return this file.", status_code=404, retryable=False)
        return UpstreamResult(payload, remaining=4979, reset_at=utcnow() + timedelta(hours=1))

    def contents(self, external_id: str, path: str) -> UpstreamResult:
        self._maybe_fail()
        catalog = json.loads((self.root / "github-contents.json").read_text())
        payload = catalog.get(f"{external_id}:{path}")
        if payload is None:
            raise CollectorError("not_found", "GitHub did not return this file.", status_code=404, retryable=False)
        return UpstreamResult(payload, remaining=4978, reset_at=utcnow() + timedelta(hours=1))

    def search_issues(self, query: str) -> UpstreamResult:
        self._maybe_fail("search")
        if self.settings.fixture_scenario == "incomplete_issues":
            payload = {"total_count": 4, "incomplete_results": True, "items": []}
            return UpstreamResult(payload, remaining=8, reset_at=utcnow() + timedelta(minutes=1))
        full_name = _qualifier(query, "repo:")
        repos = {item.get("full_name"): item for item in self._all_repositories()}
        repo = repos.get(full_name)
        if repo is None:
            raise CollectorError("not_found", "GitHub did not return this repository.", status_code=404, retryable=False)
        if self.settings.fixture_scenario == "unavailable_issues":
            return UpstreamResult(
                {"incomplete_results": False, "items": []},
                remaining=8,
                reset_at=utcnow() + timedelta(minutes=1),
            )
        if "label:bug" in query:
            total = 0
        else:
            total = repo.get("open_issues_count")
            if total is None:
                total = 0
        return UpstreamResult(
            {"total_count": int(total), "incomplete_results": False, "items": []},
            remaining=8,
            reset_at=utcnow() + timedelta(minutes=1),
        )

    def _catalog(self, as_of: datetime | None = None) -> list[dict[str, Any]]:
        search = json.loads((self.root / "github-search.json").read_text())
        metrics = json.loads((self.root / "github-metrics.json").read_text())
        day = (as_of or utcnow()).date().isoformat()
        allowed = None
        if day <= "2026-12-13":
            allowed = set(metrics["day1_ids"])
        overlay = metrics["metrics"].get(day) or metrics["metrics"].get("2026-12-20") or {}
        items = []
        for item in search["items"]:
            if "id" not in item:
                items.append(item)
                continue
            if allowed is not None and item["id"] not in allowed:
                continue
            clone = dict(item)
            extra = overlay.get(str(item["id"]))
            if extra:
                clone.update(extra)
            items.append(clone)
        return items

    def _all_repositories(self) -> list[dict[str, Any]]:
        repos = json.loads((self.root / "github-repositories.json").read_text())
        metrics = json.loads((self.root / "github-metrics.json").read_text())
        day = utcnow().date().isoformat()
        overlay = metrics["metrics"].get(day) or metrics["metrics"].get("2026-12-20") or {}
        result = []
        for item in repos:
            clone = dict(item)
            extra = overlay.get(str(item["id"]))
            if extra:
                clone.update(extra)
            result.append(self._apply_rename(clone))
        return result

    def _apply_rename(self, payload: dict[str, Any]) -> dict[str, Any]:
        external_id = str(payload.get("id") or "")
        if self.settings.fixture_scenario == "rename" or (
            external_id == "91009" and utcnow().date().isoformat() >= "2026-12-20"
        ):
            if external_id == "91009":
                payload = dict(payload)
                payload["full_name"] = "signal-yard/xr-hud"
                payload["name"] = "xr-hud"
                payload["owner"] = {
                    "login": "signal-yard",
                    "id": 92009,
                    "type": "Organization",
                    "html_url": "https://github.com/signal-yard",
                    "avatar_url": "https://avatars.githubusercontent.com/u/92009?v=4",
                }
                payload["html_url"] = "https://github.com/signal-yard/xr-hud"
        return payload

    def _maybe_fail(self, resource: str = "core") -> None:
        scenario = self.settings.fixture_scenario
        if scenario == "rate_limited":
            reset = utcnow() + timedelta(minutes=2)
            raise CollectorError(
                "rate_limited",
                "GitHub quota is exhausted.",
                status_code=429,
                retryable=True,
                retry_after_seconds=120,
                quota_reset_at=isoformat(reset),
                quota_resource=resource,
            )
        if scenario == "timeout":
            raise CollectorError("timeout", "The upstream request timed out.", status_code=504, retryable=True)


class LiveTransport:
    def __init__(self, settings: Settings) -> None:
        self.settings = settings
        self._conditional: dict[str, dict[str, Any]] = {}

    def search(self, query: str, page: int, per_page: int, sort: str | None, as_of: datetime | None = None) -> UpstreamResult:
        params = {"q": query, "page": page, "per_page": per_page}
        if sort:
            params["sort"] = sort
            params["order"] = "desc"
        return self._github("/search/repositories", params)

    def repository(self, external_id: str) -> UpstreamResult:
        return self._github(f"/repositories/{external_id}")

    def languages(self, full_name: str) -> UpstreamResult:
        return self._github(f"/repos/{full_name}/languages")

    def releases(self, full_name: str, page: int, per_page: int) -> UpstreamResult:
        return self._github(f"/repos/{full_name}/releases", {"per_page": per_page, "page": page})

    def list_issues(self, full_name: str, page: int, per_page: int, since: str | None) -> UpstreamResult:
        params: dict[str, Any] = {
            "state": "all",
            "sort": "updated",
            "direction": "asc",
            "per_page": per_page,
            "page": page,
        }
        if since:
            params["since"] = since
        return self._github(f"/repos/{full_name}/issues", params)

    def list_forks(self, full_name: str, page: int, per_page: int) -> UpstreamResult:
        return self._github(
            f"/repos/{full_name}/forks",
            {"sort": "newest", "per_page": per_page, "page": page},
        )

    def list_pulls(self, full_name: str, page: int, per_page: int) -> UpstreamResult:
        return self._github(
            f"/repos/{full_name}/pulls",
            {"state": "all", "sort": "updated", "direction": "desc", "per_page": per_page, "page": page},
        )

    def pull(self, full_name: str, number: int) -> UpstreamResult:
        return self._github(f"/repos/{full_name}/pulls/{number}")

    def pull_reviews(self, full_name: str, number: int) -> UpstreamResult:
        return self._github(f"/repos/{full_name}/pulls/{number}/reviews", {"per_page": 30, "page": 1})

    def community_profile(self, full_name: str) -> UpstreamResult:
        return self._github(f"/repos/{full_name}/community/profile")

    def readme(self, full_name: str) -> UpstreamResult:
        return self._github(f"/repos/{full_name}/readme")

    def contents(self, full_name: str, path: str) -> UpstreamResult:
        return self._github(f"/repos/{full_name}/contents/{path}")

    def search_issues(self, query: str) -> UpstreamResult:
        return self._github("/search/issues", {"q": query, "per_page": 1})

    def contributors(self, full_name: str, page: int, per_page: int) -> UpstreamResult:
        return self._github(
            f"/repos/{full_name}/contributors",
            {"per_page": per_page, "page": page, "anon": "true"},
            allow_empty=True,
        )

    def account(self, account_external_id: str) -> UpstreamResult:
        return self._github(f"/user/{account_external_id}")

    def account_repositories(self, login: str, page: int, per_page: int) -> UpstreamResult:
        return self._github(f"/users/{login}/repos", {"per_page": per_page, "page": page, "type": "owner"})

    def webxr_html(self) -> str:
        if not self.settings.webxr_live_enabled:
            raise CollectorError(
                "upstream_unavailable",
                "Live WebXR retrieval is disabled.",
                status_code=502,
                retryable=False,
            )
        url = self.settings.webxr_source_url
        parsed = urlparse(url)
        if parsed.scheme != "https" or parsed.netloc != "www.w3.org" or parsed.path != "/TR/webxr/":
            raise CollectorError(
                "invalid_request",
                "WebXR retrieval is restricted to the approved source.",
                status_code=422,
                retryable=False,
            )
        timeout = httpx.Timeout(self.settings.request_deadline_seconds, connect=self.settings.connect_timeout_seconds)
        try:
            with httpx.Client(timeout=timeout, follow_redirects=False, headers={"User-Agent": self.settings.github_user_agent}) as client:
                response = client.get(url)
        except httpx.TimeoutException as exc:
            raise CollectorError("timeout", "The WebXR source timed out.", status_code=504, retryable=True) from exc
        except httpx.HTTPError as exc:
            raise CollectorError("upstream_unavailable", "The WebXR source could not be reached.", status_code=502, retryable=True) from exc
        if response.is_redirect:
            raise CollectorError("source_changed", "The WebXR source redirected away from the approved path.", status_code=409, retryable=False)
        if response.status_code != 200:
            raise CollectorError("upstream_unavailable", "The WebXR source returned an unexpected status.", status_code=502, retryable=True)
        if len(response.content) > self.settings.max_response_bytes:
            raise CollectorError("upstream_unavailable", "The WebXR source exceeded the size limit.", status_code=502, retryable=False)
        return response.text

    def _github(self, path: str, params: dict[str, Any] | None = None, allow_empty: bool = False) -> UpstreamResult:
        cache_key = _cache_key(path, params)
        cached = self._conditional.get(cache_key)
        headers = {
            "Accept": "application/vnd.github+json",
            "User-Agent": self.settings.github_user_agent,
            "X-GitHub-Api-Version": "2022-11-28",
        }
        if self.settings.github_token:
            headers["Authorization"] = f"Bearer {self.settings.github_token}"
        request_headers = dict(headers)
        if cached and cached.get("etag"):
            request_headers["If-None-Match"] = str(cached["etag"])
        elif cached and cached.get("last_modified"):
            request_headers["If-Modified-Since"] = str(cached["last_modified"])
        timeout = httpx.Timeout(self.settings.request_deadline_seconds, connect=self.settings.connect_timeout_seconds)
        try:
            with httpx.Client(base_url=self.settings.github_api_base, timeout=timeout, headers=headers) as client:
                response = client.get(path, params=params, headers=request_headers)
                if response.status_code == 304:
                    if cached and "payload" in cached:
                        remaining = _int_header(response.headers.get("X-RateLimit-Remaining"))
                        reset_at = _reset_header(response.headers.get("X-RateLimit-Reset"))
                        return UpstreamResult(
                            cached["payload"],
                            remaining=remaining if remaining is not None else cached.get("remaining"),
                            reset_at=reset_at or cached.get("reset_at"),
                            link_next=bool(cached.get("link_next")),
                            status_code=304,
                        )
                    response = client.get(path, params=params, headers=headers)
        except httpx.TimeoutException as exc:
            raise CollectorError("timeout", "GitHub timed out.", status_code=504, retryable=True) from exc
        except httpx.HTTPError as exc:
            raise CollectorError("upstream_unavailable", "GitHub could not be reached.", status_code=502, retryable=True) from exc
        if len(response.content) > self.settings.max_response_bytes:
            raise CollectorError("upstream_unavailable", "GitHub response exceeded the size limit.", status_code=502, retryable=False)
        remaining = _int_header(response.headers.get("X-RateLimit-Remaining"))
        reset_at = _reset_header(response.headers.get("X-RateLimit-Reset"))
        retry_after = _int_header(response.headers.get("Retry-After"))
        if response.status_code in {403, 429} and (remaining == 0 or retry_after is not None or response.status_code == 429):
            wait = retry_after if retry_after is not None else 60
            if remaining == 0 and reset_at is not None:
                wait = max(wait, int((reset_at - utcnow()).total_seconds()))
            raise CollectorError(
                "rate_limited",
                "GitHub asked the collector to wait.",
                status_code=429,
                retryable=True,
                retry_after_seconds=max(wait, 60) if retry_after is None and remaining != 0 else max(wait, 1),
                quota_reset_at=isoformat(reset_at) if reset_at else None,
                quota_resource="search" if path.startswith("/search/") else "core",
            )
        if response.status_code == 404:
            raise CollectorError("not_found", "GitHub did not return this repository.", status_code=404, retryable=False)
        if allow_empty and response.status_code in {202, 204}:
            return UpstreamResult(
                [] if response.status_code == 204 else None,
                remaining=remaining,
                reset_at=reset_at,
                status_code=response.status_code,
            )
        if response.status_code >= 500:
            raise CollectorError("upstream_unavailable", "GitHub is unavailable.", status_code=502, retryable=True)
        if response.status_code == 304:
            raise CollectorError("upstream_unavailable", "GitHub returned not-modified without a cached payload.", status_code=502, retryable=True)
        if response.status_code >= 400:
            raise CollectorError("upstream_unavailable", "GitHub rejected the request.", status_code=502, retryable=False)
        link_next = 'rel="next"' in (response.headers.get("Link") or "")
        payload = response.json()
        etag = response.headers.get("ETag")
        last_modified = response.headers.get("Last-Modified")
        if etag or last_modified:
            self._conditional[cache_key] = {
                "etag": etag,
                "last_modified": last_modified,
                "payload": payload,
                "remaining": remaining,
                "reset_at": reset_at,
                "link_next": link_next,
            }
        return UpstreamResult(payload, remaining=remaining, reset_at=reset_at, link_next=link_next)


def get_transport(settings: Settings) -> FixtureTransport | LiveTransport:
    if settings.collector_mode == "live":
        return LiveTransport(settings)
    return FixtureTransport(settings)


def _qualifier(query: str, prefix: str) -> str:
    for part in query.split():
        if part.startswith(prefix):
            return part[len(prefix) :]
    return ""


def _fixture_matches(item: dict[str, Any], query: str) -> bool:
    topics = [str(topic) for topic in (item.get("topics") or [])]
    haystack = " ".join(
        [
            str(item.get("name") or ""),
            str(item.get("full_name") or ""),
            str(item.get("description") or ""),
            " ".join(topics),
        ]
    ).lower()
    topic = _qualifier(query, "topic:")
    if topic and topic not in topics:
        return False
    excluded = _qualifier(query, "-topic:")
    if excluded and excluded in topics:
        return False
    language = _qualifier(query, "language:")
    if language and str(item.get("language") or "").lower() != language.lower():
        return False
    repo = _qualifier(query, "repo:")
    if repo and str(item.get("full_name") or "") != repo:
        return False
    if "created:>=" in query:
        cutoff = _date_qualifier(query, "created:>=")
        if not item.get("created_at") or item["created_at"][:10] < cutoff:
            return False
    if "pushed:>=" in query:
        cutoff = _date_qualifier(query, "pushed:>=")
        if not item.get("pushed_at") or item["pushed_at"][:10] < cutoff:
            return False
    created_range = _qualifier(query, "created:")
    if created_range and ".." in created_range:
        start, end = created_range.split("..", 1)
        created = (item.get("created_at") or "")[:10]
        if not created or created < start[:10] or created > end[:10]:
            return False
    keywords = _fixture_keywords(query)
    if keywords and not any(keyword in haystack for keyword in keywords):
        return False
    return True


def _fixture_keywords(query: str) -> list[str]:
    cleaned = query
    for token in query.split():
        if ":" in token or token in {"OR", "AND", "NOT"}:
            cleaned = cleaned.replace(token, " ")
    cleaned = cleaned.replace("(", " ").replace(")", " ").replace('"', " ")
    words = [word.lower() for word in cleaned.split() if len(word) >= 2]
    skip = {"in", "name", "description", "topics", "readme", "is", "public", "fork", "false", "archived"}
    return [word for word in words if word not in skip]


def _date_qualifier(query: str, prefix: str) -> str:
    value = _qualifier(query, prefix)
    return value[:10]


def _int_header(value: str | None) -> int | None:
    if value is None:
        return None
    try:
        return int(value)
    except ValueError:
        return None


def _reset_header(value: str | None) -> datetime | None:
    number = _int_header(value)
    if number is None:
        return None
    return datetime.fromtimestamp(number, tz=UTC)


def _cache_key(path: str, params: dict[str, Any] | None) -> str:
    if not params:
        return path
    encoded = "&".join(f"{key}={params[key]}" for key in sorted(params))
    return f"{path}?{encoded}"
