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
    owner_payload = payload.get("owner") if isinstance(payload.get("owner"), dict) else {}
    owner = owner_payload.get("login")
    name = payload.get("name")
    if not full_name or not owner or not name:
        raise ValueError("repository identity incomplete")
    owner_id = owner_payload.get("id")
    owner_external_id = None
    if isinstance(owner_id, int) and not isinstance(owner_id, bool) and owner_id > 0:
        owner_external_id = str(owner_id)
    owner_type = owner_payload.get("type")
    if owner_type not in {"User", "Organization", "Bot"}:
        owner_type = None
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
        "owner_external_id": owner_external_id,
        "owner_type": owner_type,
        "owner_html_url": f"https://github.com/{owner}",
        "owner_avatar_url": clean_text(owner_payload.get("avatar_url"), 300),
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
        "parent_external_id": repository_ref_id(payload.get("parent")),
        "parent_full_name": repository_ref_name(payload.get("parent")),
        "source_external_id": repository_ref_id(payload.get("source")),
        "source_full_name": repository_ref_name(payload.get("source")),
    }


def repository_ref_id(payload: Any) -> str | None:
    if not isinstance(payload, dict):
        return None
    repo_id = payload.get("id")
    if isinstance(repo_id, bool) or not isinstance(repo_id, int) or repo_id <= 0:
        return None
    return str(repo_id)


def repository_ref_name(payload: Any) -> str | None:
    if not isinstance(payload, dict):
        return None
    return clean_text(payload.get("full_name"), 200)


def normalize_contributor(payload: dict[str, Any]) -> dict[str, Any] | None:
    if not isinstance(payload, dict):
        raise ValueError("contributor row is not an object")
    contributions = payload.get("contributions")
    if isinstance(contributions, bool) or not isinstance(contributions, int) or contributions < 0:
        raise ValueError("contributor contributions missing")
    account_type = payload.get("type")
    account_id = payload.get("id")
    login = payload.get("login") or payload.get("name") or payload.get("email")
    anonymous = account_type == "Anonymous" or not isinstance(account_id, int) or isinstance(account_id, bool) or account_id <= 0
    if anonymous:
        return {
            "anonymous": True,
            "login": clean_text(login, 200),
            "contributions": contributions,
        }
    if not login:
        raise ValueError("contributor login missing")
    html_url = payload.get("html_url")
    if not isinstance(html_url, str) or not html_url.startswith("https://github.com/"):
        html_url = f"https://github.com/{login}"
    return {
        "anonymous": False,
        "account_external_id": str(account_id),
        "login": str(login)[:100],
        "account_type": account_type if account_type in {"User", "Organization", "Bot"} else None,
        "html_url": html_url.split("?", 1)[0],
        "avatar_url": clean_text(payload.get("avatar_url"), 300),
        "contributions": contributions,
    }


def normalize_account_ref(payload: Any) -> dict[str, Any] | None:
    if not isinstance(payload, dict):
        return None
    account_id = payload.get("id")
    login = payload.get("login")
    if isinstance(account_id, bool) or not isinstance(account_id, int) or account_id <= 0 or not login:
        return None
    account_type = payload.get("type")
    html_url = payload.get("html_url")
    if not isinstance(html_url, str) or not html_url.startswith("https://github.com/"):
        html_url = f"https://github.com/{login}"
    return {
        "account_external_id": str(account_id),
        "login": str(login)[:100],
        "account_type": account_type if account_type in {"User", "Organization", "Bot"} else None,
        "html_url": html_url.split("?", 1)[0],
        "avatar_url": clean_text(payload.get("avatar_url"), 300),
    }


def normalize_labels(values: Any) -> list[str]:
    if values is None:
        return []
    if not isinstance(values, list):
        raise ValueError("labels must be a list")
    labels: list[str] = []
    for item in values:
        name = item.get("name") if isinstance(item, dict) else item
        text = clean_text(name, 100)
        if text and text not in labels:
            labels.append(text)
        if len(labels) == 30:
            break
    return labels


def normalize_issue(payload: dict[str, Any]) -> dict[str, Any] | None:
    if not isinstance(payload, dict):
        raise ValueError("issue row is not an object")
    if payload.get("pull_request"):
        return None
    issue_id = payload.get("id")
    number = payload.get("number")
    if isinstance(issue_id, bool) or not isinstance(issue_id, int):
        raise ValueError("issue id missing")
    if isinstance(number, bool) or not isinstance(number, int) or number < 1:
        raise ValueError("issue number missing")
    created_at = parse_utc(payload.get("created_at"))
    updated_at = parse_utc(payload.get("updated_at"))
    if created_at is None or updated_at is None:
        raise ValueError("issue timestamps missing")
    html_url = payload.get("html_url")
    if not isinstance(html_url, str) or "/issues/" not in html_url or not html_url.startswith("https://github.com/"):
        raise ValueError("issue url invalid")
    state = payload.get("state")
    if state not in {"open", "closed"}:
        raise ValueError("issue state invalid")
    title = clean_text(payload.get("title"), 300)
    if not title:
        raise ValueError("issue title missing")
    assignees, assignee_count = normalize_assignees(payload)
    comments = payload.get("comments") if "comments" in payload else None
    if comments is not None and (isinstance(comments, bool) or not isinstance(comments, int) or comments < 0):
        comments = None
    return {
        "external_id": str(issue_id),
        "number": number,
        "title": title,
        "state": state,
        "html_url": html_url.split("?", 1)[0],
        "labels": normalize_labels(payload.get("labels")),
        "reporter": normalize_account_ref(payload.get("user")),
        "closer": normalize_account_ref(payload.get("closed_by")),
        "assignees": assignees,
        "assignee_count": assignee_count,
        "comment_count": comments,
        "github_created_at": created_at,
        "github_updated_at": updated_at,
        "closed_at": parse_utc(payload.get("closed_at")),
    }


def normalize_assignees(payload: dict[str, Any]) -> tuple[list[dict[str, Any]] | None, int | None]:
    if "assignees" not in payload and "assignee" not in payload:
        return None, None
    rows = payload.get("assignees")
    if rows is None and payload.get("assignee"):
        rows = [payload.get("assignee")]
    if rows is None:
        rows = []
    if not isinstance(rows, list):
        return None, None
    assignees: list[dict[str, Any]] = []
    for row in rows:
        ref = normalize_account_ref(row)
        if ref and ref not in assignees:
            assignees.append(ref)
        if len(assignees) == 10:
            break
    return assignees, len(assignees)


def normalize_pull(payload: dict[str, Any]) -> dict[str, Any]:
    if not isinstance(payload, dict):
        raise ValueError("pull request row is not an object")
    pull_id = payload.get("id")
    number = payload.get("number")
    if isinstance(pull_id, bool) or not isinstance(pull_id, int):
        raise ValueError("pull request id missing")
    if isinstance(number, bool) or not isinstance(number, int) or number < 1:
        raise ValueError("pull request number missing")
    created_at = parse_utc(payload.get("created_at"))
    updated_at = parse_utc(payload.get("updated_at"))
    if created_at is None or updated_at is None:
        raise ValueError("pull request timestamps missing")
    html_url = payload.get("html_url")
    if not isinstance(html_url, str) or "/pull/" not in html_url or not html_url.startswith("https://github.com/"):
        raise ValueError("pull request url invalid")
    state = payload.get("state")
    if state not in {"open", "closed"}:
        raise ValueError("pull request state invalid")
    title = clean_text(payload.get("title"), 300)
    if not title:
        raise ValueError("pull request title missing")
    return {
        "external_id": str(pull_id),
        "number": number,
        "title": title,
        "state": state,
        "draft": bool(payload.get("draft")),
        "html_url": html_url.split("?", 1)[0],
        "author": normalize_account_ref(payload.get("user")),
        "merger": normalize_account_ref(payload.get("merged_by")),
        "github_created_at": created_at,
        "github_updated_at": updated_at,
        "closed_at": parse_utc(payload.get("closed_at")),
        "merged_at": parse_utc(payload.get("merged_at")),
    }


def normalize_review(payload: dict[str, Any]) -> dict[str, Any]:
    if not isinstance(payload, dict):
        raise ValueError("review row is not an object")
    review_id = payload.get("id")
    if isinstance(review_id, bool) or not isinstance(review_id, int):
        raise ValueError("review id missing")
    submitted_at = parse_utc(payload.get("submitted_at"))
    state = clean_text(payload.get("state"), 40) or "COMMENTED"
    html_url = payload.get("html_url")
    if html_url is not None and (not isinstance(html_url, str) or not html_url.startswith("https://github.com/")):
        raise ValueError("review url invalid")
    return {
        "external_id": str(review_id),
        "state": state,
        "html_url": html_url.split("?", 1)[0] if isinstance(html_url, str) else None,
        "reviewer": normalize_account_ref(payload.get("user")),
        "submitted_at": submitted_at,
    }


def normalize_community_profile(payload: dict[str, Any]) -> dict[str, Any]:
    if not isinstance(payload, dict):
        raise ValueError("community profile is not an object")
    files = payload.get("files") if isinstance(payload.get("files"), dict) else {}
    health = payload.get("health_percentage")
    if health is not None and (isinstance(health, bool) or not isinstance(health, int) or health < 0 or health > 100):
        health = None
    return {
        "health_percentage": health,
        "has_code_of_conduct": bool(files.get("code_of_conduct")),
        "has_contributing": bool(files.get("contributing")),
        "has_issue_template": bool(files.get("issue_template")),
        "has_pull_request_template": bool(files.get("pull_request_template")),
        "has_license": bool(files.get("license")),
        "has_readme": bool(files.get("readme")),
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
