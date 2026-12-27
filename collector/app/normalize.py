from __future__ import annotations

import html
import re
from datetime import UTC, datetime
from typing import Any
from urllib.parse import urlparse

GITHUB_URL = re.compile(r"^https://github\.com/[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+/?$")
TOPIC_RE = re.compile(r"^[a-z0-9]+(?:-[a-z0-9]+)*$")
TAG_RE = re.compile(r"<[^>]+>")


def parse_utc(value: Any) -> datetime | None:
    if value in (None, ""):
        return None
    if isinstance(value, datetime):
        parsed = value
    else:
        text = str(value).replace("Z", "+00:00")
        parsed = datetime.fromisoformat(text)
    if parsed.tzinfo is None:
        parsed = parsed.replace(tzinfo=UTC)
    return parsed.astimezone(UTC)


def clean_text(value: Any, limit: int) -> str | None:
    if value is None:
        return None
    text = html.unescape(TAG_RE.sub("", str(value)))
    text = re.sub(r"\s+", " ", text).strip()
    if not text:
        return None
    return text[:limit]


def optional_count(value: Any) -> int | None:
    if value is None:
        return None
    if isinstance(value, bool) or not isinstance(value, int):
        raise ValueError("count must be an integer or null")
    if value < 0:
        raise ValueError("count must be >= 0")
    return value


def canonical_github_url(url: Any) -> str:
    if not isinstance(url, str):
        raise ValueError("missing url")
    parsed = urlparse(url)
    if parsed.scheme != "https" or parsed.netloc != "github.com":
        raise ValueError("url is not a canonical GitHub URL")
    cleaned = f"https://github.com{parsed.path.rstrip('/')}"
    if not GITHUB_URL.match(cleaned) and "/releases/" not in parsed.path:
        # Release URLs include extra path segments.
        if not parsed.path.startswith("/") or ".." in parsed.path:
            raise ValueError("url is not a canonical GitHub URL")
    return cleaned if "/releases/" not in parsed.path else url.split("?", 1)[0]


def normalize_topics(values: Any) -> list[str]:
    if values is None:
        return []
    if not isinstance(values, list):
        raise ValueError("topics must be a list")
    topics: list[str] = []
    for item in values:
        slug = str(item).strip().lower()
        if TOPIC_RE.match(slug) and slug not in topics:
            topics.append(slug)
        if len(topics) == 20:
            break
    return topics


def license_spdx(payload: Any) -> str | None:
    if not payload:
        return None
    if isinstance(payload, dict):
        spdx = payload.get("spdx_id")
        if spdx in (None, "", "NOASSERTION"):
            return None
        return str(spdx)[:50]
    return None


def visibility_of(payload: dict[str, Any]) -> str:
    visibility = payload.get("visibility")
    if visibility in {"public", "private", "internal"}:
        return visibility
    if payload.get("private") is True:
        return "private"
    if payload.get("private") is False:
        return "public"
    raise ValueError("visibility unavailable")


def normalize_repository(payload: dict[str, Any]) -> dict[str, Any]:
    if not isinstance(payload, dict):
        raise ValueError("repository row is not an object")
    repo_id = payload.get("id")
    if isinstance(repo_id, bool) or not isinstance(repo_id, int):
        raise ValueError("repository id missing")
    full_name = payload.get("full_name")
    owner = (payload.get("owner") or {}).get("login") if isinstance(payload.get("owner"), dict) else None
    name = payload.get("name")
    if not full_name or not owner or not name:
        raise ValueError("repository identity incomplete")
    created_at = parse_utc(payload.get("created_at"))
    if created_at is None:
        raise ValueError("created_at missing")
    html_url = canonical_github_url(payload.get("html_url"))
    expected = f"https://github.com/{full_name}"
    if html_url.rstrip("/") != expected:
        raise ValueError("html_url does not match full_name")
    return {
        "external_id": str(repo_id),
        "full_name": str(full_name),
        "owner": str(owner),
        "name": str(name),
        "html_url": expected,
        "description": clean_text(payload.get("description"), 500),
        "language": clean_text(payload.get("language"), 50),
        "license_spdx": license_spdx(payload.get("license")),
        "topics": normalize_topics(payload.get("topics")),
        "stars": optional_count(payload.get("stargazers_count")),
        "forks": optional_count(payload.get("forks_count")),
        "open_issues": optional_count(payload.get("open_issues_count")),
        "created_at": created_at,
        "pushed_at": parse_utc(payload.get("pushed_at")),
        "updated_at": parse_utc(payload.get("updated_at")),
        "archived": bool(payload.get("archived")),
        "fork": bool(payload.get("fork")),
        "visibility": visibility_of(payload),
        "default_branch": clean_text(payload.get("default_branch"), 100),
    }


def normalize_release(payload: dict[str, Any]) -> dict[str, Any] | None:
    if payload.get("draft") is True:
        return None
    release_id = payload.get("id")
    if isinstance(release_id, bool) or not isinstance(release_id, int):
        raise ValueError("release id missing")
    created_at = parse_utc(payload.get("created_at"))
    if created_at is None:
        raise ValueError("release created_at missing")
    html_url = payload.get("html_url")
    if not isinstance(html_url, str) or not html_url.startswith("https://github.com/"):
        raise ValueError("release url invalid")
    tag_name = clean_text(payload.get("tag_name"), 200)
    if not tag_name:
        raise ValueError("tag_name missing")
    return {
        "external_release_id": str(release_id),
        "tag_name": tag_name,
        "name": clean_text(payload.get("name"), 200),
        "html_url": html_url.split("?", 1)[0],
        "prerelease": bool(payload.get("prerelease")),
        "published_at": parse_utc(payload.get("published_at")),
        "created_at": created_at,
    }
