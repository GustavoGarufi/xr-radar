from datetime import datetime
from typing import Literal
from uuid import UUID

from pydantic import BaseModel, ConfigDict, Field, HttpUrl


class StrictModel(BaseModel):
    model_config = ConfigDict(extra="forbid")


class SearchRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    as_of: datetime
    topic: str = Field(pattern=r"^[a-z0-9]+(?:-[a-z0-9]+)*$", min_length=1, max_length=50)
    mode: Literal["new", "active", "popular"]
    page: int = Field(ge=1, le=40)
    per_page: int = Field(ge=1, le=25)
    created_within_days: int = Field(default=14, ge=1, le=90)
    pushed_within_days: int = Field(default=30, ge=1, le=90)
    source: Literal[
        "topic",
        "keyword",
        "technology",
        "recent_created",
        "recent_updated",
        "date_partition",
        "untagged",
        "curated_list",
    ] = "topic"
    source_key: str | None = Field(default=None, min_length=1, max_length=160)
    query: str | None = Field(default=None, min_length=1, max_length=256)
    partition_id: int | None = Field(default=None, ge=1)
    range_start: str | None = Field(default=None, pattern=r"^\d{4}-\d{2}-\d{2}$")
    range_end: str | None = Field(default=None, pattern=r"^\d{4}-\d{2}-\d{2}$")


class RepositoryRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")


class LanguagesRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")


class ReleasesRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")
    page: int = Field(default=1, ge=1, le=10)
    per_page: int = Field(default=100, ge=1, le=100)
    max_pages: int = Field(default=2, ge=1, le=5)


class WebxrRequest(StrictModel):
    run_id: UUID
    unit_id: UUID


class IssuesRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")
    full_name: str | None = Field(default=None, pattern=r"^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$", min_length=3, max_length=200)


class ContributorsRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")
    per_page: int = Field(default=100, ge=1, le=100)
    max_pages: int = Field(default=2, ge=1, le=5)


class IssueListRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")
    since: datetime | None = None
    page: int = Field(default=1, ge=1, le=100)
    per_page: int = Field(default=50, ge=1, le=100)
    max_pages: int = Field(default=2, ge=1, le=5)


class ForksRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")
    page: int = Field(default=1, ge=1, le=10)
    per_page: int = Field(default=30, ge=1, le=30)
    max_pages: int = Field(default=1, ge=1, le=2)


class PullsRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")
    since: datetime | None = None
    page: int = Field(default=1, ge=1, le=100)
    per_page: int = Field(default=50, ge=1, le=100)
    max_pages: int = Field(default=2, ge=1, le=5)
    known_merged_ids: list[str] = Field(default_factory=list, max_length=200)
    merged_by_limit: int = Field(default=3, ge=0, le=10)
    review_sample: int = Field(default=2, ge=0, le=5)


class CommunityProfileRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")


class CompatibilityRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")


class ReadmeRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")
    etag: str | None = Field(default=None, max_length=200)


class AccountRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    account_external_id: str = Field(pattern=r"^[0-9]+$")


class AccountRepositoriesRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    account_external_id: str = Field(pattern=r"^[0-9]+$")
    page: int = Field(default=1, ge=1, le=10)
    per_page: int = Field(default=10, ge=1, le=25)


class Quota(StrictModel):
    resource: Literal["search", "core"]
    remaining: int | None = Field(default=None, ge=0)
    reset_at: datetime | None = None


class RepositoryRecord(StrictModel):
    external_id: str
    full_name: str
    owner: str
    owner_external_id: str | None = None
    owner_type: Literal["User", "Organization", "Bot"] | None = None
    owner_html_url: str | None = None
    owner_avatar_url: str | None = None
    name: str
    html_url: str
    description: str | None
    language: str | None
    license_spdx: str | None
    topics: list[str]
    stars: int | None
    forks: int | None
    open_issues: int | None
    created_at: datetime
    pushed_at: datetime | None
    updated_at: datetime | None
    archived: bool
    fork: bool
    visibility: Literal["public", "private", "internal"]
    default_branch: str | None
    parent_external_id: str | None = None
    parent_full_name: str | None = None
    source_external_id: str | None = None
    source_full_name: str | None = None


class LanguageRecord(StrictModel):
    name: str = Field(min_length=1, max_length=100)
    bytes: int = Field(ge=0)


class ReleaseRecord(StrictModel):
    external_release_id: str
    tag_name: str
    name: str | None
    html_url: str
    prerelease: bool
    published_at: datetime | None
    created_at: datetime


class RejectedSearchRecord(StrictModel):
    external_id: str | None = None
    full_name: str | None = None
    owner: str | None = None
    name: str | None = None
    description: str | None = None
    topics: list[str] = Field(default_factory=list)
    reason: Literal["fork", "private", "archived", "malformed"]


class SearchResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    topic: str
    mode: Literal["new", "active", "popular"]
    page: int
    per_page: int
    items: list[RepositoryRecord]
    rejected: list[RejectedSearchRecord]
    rejected_count: int
    incomplete_results: bool
    capped: bool
    has_more: bool
    github_total_count: int | None
    quota: Quota
    source: Literal[
        "topic",
        "keyword",
        "technology",
        "recent_created",
        "recent_updated",
        "date_partition",
        "untagged",
        "curated_list",
    ]
    query: str


class RepositoryResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    repository: RepositoryRecord
    quota: Quota


class LanguagesResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    items: list[LanguageRecord]
    quota: Quota


class ReleasesResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    items: list[ReleaseRecord]
    rejected_count: int
    page: int
    per_page: int
    pages_fetched: int
    has_more: bool
    next_page: int | None
    quota: Quota


class WebxrResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    title: str
    published_on: str
    source_url: str
    publisher: str


class IssuesResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    open_issues: int | None
    open_bugs: int | None
    quota: Quota


class ContributorRecord(StrictModel):
    account_external_id: str
    login: str
    account_type: Literal["User", "Organization", "Bot"] | None
    html_url: str
    avatar_url: str | None
    contributions: int = Field(ge=0)


class ContributorsResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    items: list[ContributorRecord]
    anonymous_remainder: int | None
    available: bool
    coverage_reason: str | None
    incomplete: bool
    has_more: bool
    quota: Quota


class AccountRef(StrictModel):
    account_external_id: str
    login: str
    account_type: Literal["User", "Organization", "Bot"] | None
    html_url: str
    avatar_url: str | None


class IssueRecord(StrictModel):
    external_id: str
    number: int = Field(ge=1)
    title: str
    state: Literal["open", "closed"]
    html_url: str
    labels: list[str]
    reporter: AccountRef | None
    closer: AccountRef | None
    assignees: list[AccountRef] | None = None
    assignee_count: int | None = Field(default=None, ge=0)
    comment_count: int | None = Field(default=None, ge=0)
    github_created_at: datetime
    github_updated_at: datetime
    closed_at: datetime | None


class IssueListResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    items: list[IssueRecord]
    dropped_pull_requests: int
    rejected_count: int
    page: int
    per_page: int
    pages_fetched: int
    has_more: bool
    capped: bool
    incomplete: bool
    next_page: int | None
    since: datetime | None
    newest_updated_at: datetime | None
    quota: Quota


class ReviewRecord(StrictModel):
    external_id: str
    state: str
    html_url: str | None
    reviewer: AccountRef | None
    submitted_at: datetime | None


class PullRecord(StrictModel):
    external_id: str
    number: int = Field(ge=1)
    title: str
    state: Literal["open", "closed"]
    draft: bool
    html_url: str
    author: AccountRef | None
    merger: AccountRef | None
    github_created_at: datetime
    github_updated_at: datetime
    closed_at: datetime | None
    merged_at: datetime | None
    reviews: list[ReviewRecord]
    reviews_sampled: bool


class PullsResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    items: list[PullRecord]
    rejected_count: int
    page: int
    per_page: int
    pages_fetched: int
    has_more: bool
    capped: bool
    incomplete: bool
    next_page: int | None
    since: datetime | None
    newest_updated_at: datetime | None
    merged_by_fetched: int
    reviews_sampled: int
    quota: Quota


class CompatibilityFact(StrictModel):
    fact_kind: Literal["engine", "runtime", "device", "platform"]
    normalized_value: str = Field(min_length=1, max_length=80)
    display_value: str = Field(min_length=1, max_length=80)
    source_path: str = Field(min_length=1, max_length=240)
    source_url: str = Field(min_length=1, max_length=500)
    excerpt: str = Field(min_length=1, max_length=240)
    observed_at: datetime


class CompatibilitySource(StrictModel):
    path: str = Field(min_length=1, max_length=240)
    url: str = Field(min_length=1, max_length=500)
    excerpt: str = Field(max_length=240)
    observed_at: datetime


class CompatibilityResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    available: bool
    coverage_reason: Literal["readme_missing", "not_documented"] | None
    sources: list[CompatibilitySource]
    facts: list[CompatibilityFact]
    request_count: int = Field(ge=1, le=3)
    quota: Quota


class ReadmeResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    available: bool
    path: str | None
    html_url: str | None
    markdown: str | None
    truncated: bool
    encoding: str | None
    etag: str | None
    not_modified: bool
    quota: Quota


class CommunityProfileResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    available: bool
    coverage_reason: str | None
    health_percentage: int | None
    has_code_of_conduct: bool | None
    has_contributing: bool | None
    has_issue_template: bool | None
    has_pull_request_template: bool | None
    has_license: bool | None
    has_readme: bool | None
    quota: Quota


class AccountResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    account_external_id: str
    login: str
    account_type: Literal["User", "Organization", "Bot"] | None
    html_url: str | None
    avatar_url: str | None
    quota: Quota


class AccountRepositoriesResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    account_external_id: str
    login: str
    account_type: Literal["User", "Organization", "Bot"] | None
    items: list[RepositoryRecord]
    rejected: list[RejectedSearchRecord]
    rejected_count: int
    has_more: bool
    quota: Quota


class ForkRecord(StrictModel):
    external_id: str
    full_name: str
    owner: str
    owner_external_id: str | None = None
    html_url: str
    description: str | None = None
    stars: int | None = None
    forks: int | None = None
    created_at: datetime
    pushed_at: datetime | None = None
    updated_at: datetime | None = None
    archived: bool
    fork: bool
    visibility: Literal["public", "private", "internal"]
    default_branch: str | None = None
    parent_external_id: str | None = None
    parent_full_name: str | None = None
    source_external_id: str | None = None
    source_full_name: str | None = None


class ForksResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    items: list[ForkRecord]
    rejected_count: int
    page: int
    per_page: int
    pages_fetched: int
    has_more: bool
    capped: bool
    incomplete: bool
    next_page: int | None
    quota: Quota


class HealthResponse(StrictModel):
    status: Literal["ok"]
