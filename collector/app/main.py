from fastapi import Depends, FastAPI, Header, Request
from fastapi.exceptions import RequestValidationError
from starlette.exceptions import HTTPException as StarletteHTTPException

from app.config import get_settings
from app.errors import (
    CollectorError,
    collector_error_handler,
    http_error_handler,
    unhandled_error_handler,
    validation_error_handler,
)
from app.schemas import (
    HealthResponse,
    AccountRequest,
    AccountResponse,
    AccountRepositoriesRequest,
    AccountRepositoriesResponse,
    CommunityProfileRequest,
    CommunityProfileResponse,
    CompatibilityRequest,
    CompatibilityResponse,
    ReadmeRequest,
    ReadmeResponse,
    ContributorsRequest,
    ContributorsResponse,
    ForksRequest,
    ForksResponse,
    IssueListRequest,
    IssueListResponse,
    IssuesRequest,
    IssuesResponse,
    PullsRequest,
    PullsResponse,
    LanguagesRequest,
    LanguagesResponse,
    ReleasesRequest,
    ReleasesResponse,
    RepositoryRequest,
    RepositoryResponse,
    SearchRequest,
    SearchResponse,
    WebxrRequest,
    WebxrResponse,
)
from app.service import CollectorService

settings = get_settings()

app = FastAPI(
    title="XR Radar Collector",
    version="1.0.0",
    docs_url=None,
    redoc_url=None,
)
app.add_exception_handler(CollectorError, collector_error_handler)
app.add_exception_handler(RequestValidationError, validation_error_handler)
app.add_exception_handler(StarletteHTTPException, http_error_handler)
app.add_exception_handler(Exception, unhandled_error_handler)


def require_token(authorization: str | None = Header(default=None)) -> None:
    expected = f"Bearer {get_settings().collector_service_token}"
    if authorization != expected:
        raise CollectorError(
            "unauthorized",
            "Collector authentication failed.",
            status_code=401,
            retryable=False,
        )


def service() -> CollectorService:
    return CollectorService(get_settings())


@app.middleware("http")
async def capture_ids(request: Request, call_next):
    request.state.run_id = None
    request.state.unit_id = None
    if request.method == "POST":
        try:
            body = await request.json()
            if isinstance(body, dict):
                request.state.run_id = body.get("run_id")
                request.state.unit_id = body.get("unit_id")
        except Exception:
            pass
    return await call_next(request)


@app.get("/health", response_model=HealthResponse)
def health() -> HealthResponse:
    return HealthResponse(status="ok")


@app.post("/v1/search", response_model=SearchResponse, dependencies=[Depends(require_token)])
def search(payload: SearchRequest, collector: CollectorService = Depends(service)) -> SearchResponse:
    try:
        return collector.search(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/repository", response_model=RepositoryResponse, dependencies=[Depends(require_token)])
def repository(payload: RepositoryRequest, collector: CollectorService = Depends(service)) -> RepositoryResponse:
    try:
        return collector.repository(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/languages", response_model=LanguagesResponse, dependencies=[Depends(require_token)])
def languages(payload: LanguagesRequest, collector: CollectorService = Depends(service)) -> LanguagesResponse:
    try:
        return collector.languages(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/releases", response_model=ReleasesResponse, dependencies=[Depends(require_token)])
def releases(payload: ReleasesRequest, collector: CollectorService = Depends(service)) -> ReleasesResponse:
    try:
        return collector.releases(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/issues", response_model=IssuesResponse, dependencies=[Depends(require_token)])
def issues(payload: IssuesRequest, collector: CollectorService = Depends(service)) -> IssuesResponse:
    try:
        return collector.issues(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/issue-list", response_model=IssueListResponse, dependencies=[Depends(require_token)])
def issue_list(payload: IssueListRequest, collector: CollectorService = Depends(service)) -> IssueListResponse:
    try:
        return collector.issue_list(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/forks", response_model=ForksResponse, dependencies=[Depends(require_token)])
def forks(payload: ForksRequest, collector: CollectorService = Depends(service)) -> ForksResponse:
    try:
        return collector.forks(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/pulls", response_model=PullsResponse, dependencies=[Depends(require_token)])
def pulls(payload: PullsRequest, collector: CollectorService = Depends(service)) -> PullsResponse:
    try:
        return collector.pulls(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/community-profile", response_model=CommunityProfileResponse, dependencies=[Depends(require_token)])
def community_profile(
    payload: CommunityProfileRequest,
    collector: CollectorService = Depends(service),
) -> CommunityProfileResponse:
    try:
        return collector.community_profile(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/readme", response_model=ReadmeResponse, dependencies=[Depends(require_token)])
def readme(payload: ReadmeRequest, collector: CollectorService = Depends(service)) -> ReadmeResponse:
    try:
        return collector.readme(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/compatibility", response_model=CompatibilityResponse, dependencies=[Depends(require_token)])
def compatibility(
    payload: CompatibilityRequest,
    collector: CollectorService = Depends(service),
) -> CompatibilityResponse:
    try:
        return collector.compatibility(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/contributors", response_model=ContributorsResponse, dependencies=[Depends(require_token)])
def contributors(payload: ContributorsRequest, collector: CollectorService = Depends(service)) -> ContributorsResponse:
    try:
        return collector.contributors(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/account", response_model=AccountResponse, dependencies=[Depends(require_token)])
def account(payload: AccountRequest, collector: CollectorService = Depends(service)) -> AccountResponse:
    try:
        return collector.account(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/account-repositories", response_model=AccountRepositoriesResponse, dependencies=[Depends(require_token)])
def account_repositories(
    payload: AccountRepositoriesRequest,
    collector: CollectorService = Depends(service),
) -> AccountRepositoriesResponse:
    try:
        return collector.account_repositories(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise


@app.post("/v1/webxr", response_model=WebxrResponse, dependencies=[Depends(require_token)])
def webxr(payload: WebxrRequest, collector: CollectorService = Depends(service)) -> WebxrResponse:
    try:
        return collector.webxr(payload)
    except CollectorError as exc:
        exc.run_id = str(payload.run_id)
        exc.unit_id = str(payload.unit_id)
        raise
