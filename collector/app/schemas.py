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
    page: int = Field(ge=1, le=2)
    per_page: int = Field(ge=1, le=25)
    created_within_days: int = Field(default=14, ge=1, le=90)
    pushed_within_days: int = Field(default=30, ge=1, le=90)


class RepositoryRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")


class ReleasesRequest(StrictModel):
    run_id: UUID
    unit_id: UUID
    external_id: str = Field(pattern=r"^[0-9]+$")
    per_page: int = Field(default=10, ge=1, le=10)


class WebxrRequest(StrictModel):
    run_id: UUID
    unit_id: UUID


class Quota(StrictModel):
    resource: Literal["search", "core"]
    remaining: int | None = Field(default=None, ge=0)
    reset_at: datetime | None = None


class RepositoryRecord(StrictModel):
    external_id: str
    full_name: str
    owner: str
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


class ReleaseRecord(StrictModel):
    external_release_id: str
    tag_name: str
    name: str | None
    html_url: str
    prerelease: bool
    published_at: datetime | None
    created_at: datetime


class SearchResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    topic: str
    mode: Literal["new", "active", "popular"]
    page: int
    per_page: int
    items: list[RepositoryRecord]
    rejected_count: int
    incomplete_results: bool
    capped: bool
    has_more: bool
    github_total_count: int | None
    quota: Quota


class RepositoryResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    repository: RepositoryRecord
    quota: Quota


class ReleasesResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    external_id: str
    full_name: str
    items: list[ReleaseRecord]
    rejected_count: int
    has_more: bool
    quota: Quota


class WebxrResponse(StrictModel):
    run_id: UUID
    unit_id: UUID
    acquired_at: datetime
    title: str
    published_on: str
    source_url: str
    publisher: str


class HealthResponse(StrictModel):
    status: Literal["ok"]
