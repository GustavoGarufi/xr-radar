from typing import Any

from fastapi import Request
from fastapi.exceptions import RequestValidationError
from fastapi.responses import JSONResponse
from starlette.exceptions import HTTPException as StarletteHTTPException


class CollectorError(Exception):
    def __init__(
        self,
        code: str,
        message: str,
        *,
        status_code: int,
        retryable: bool,
        retry_after_seconds: int | None = None,
        quota_reset_at: str | None = None,
        quota_resource: str | None = None,
        run_id: str | None = None,
        unit_id: str | None = None,
    ) -> None:
        super().__init__(message)
        self.code = code
        self.message = message
        self.status_code = status_code
        self.retryable = retryable
        self.retry_after_seconds = retry_after_seconds
        self.quota_reset_at = quota_reset_at
        self.quota_resource = quota_resource
        self.run_id = run_id
        self.unit_id = unit_id

    def envelope(self) -> dict[str, Any]:
        error = {
            "code": self.code,
            "message": self.message,
            "retryable": self.retryable,
            "retry_after_seconds": self.retry_after_seconds,
            "quota_reset_at": self.quota_reset_at,
        }
        if self.quota_resource is not None:
            error["quota_resource"] = self.quota_resource
        return {
            "error": error,
            "run_id": self.run_id,
            "unit_id": self.unit_id,
        }


def error_response(error: CollectorError) -> JSONResponse:
    headers = {}
    if error.retry_after_seconds is not None:
        headers["Retry-After"] = str(error.retry_after_seconds)
    return JSONResponse(status_code=error.status_code, content=error.envelope(), headers=headers)


async def collector_error_handler(_request: Request, exc: CollectorError) -> JSONResponse:
    return error_response(exc)


async def validation_error_handler(request: Request, exc: RequestValidationError) -> JSONResponse:
    run_id, unit_id = _ids_from_request(request)
    error = CollectorError(
        "invalid_request",
        "Request did not match the collector contract.",
        status_code=422,
        retryable=False,
        run_id=run_id,
        unit_id=unit_id,
    )
    return error_response(error)


async def http_error_handler(request: Request, exc: StarletteHTTPException) -> JSONResponse:
    run_id, unit_id = _ids_from_request(request)
    if exc.status_code == 401:
        code, retryable = "unauthorized", False
        message = "Collector authentication failed."
    elif exc.status_code == 404:
        code, retryable = "not_found", False
        message = "The requested collector route was not found."
    else:
        code, retryable = "internal_error", False
        message = "The collector could not complete the request."
    error = CollectorError(
        code,
        message,
        status_code=exc.status_code,
        retryable=retryable,
        run_id=run_id,
        unit_id=unit_id,
    )
    return error_response(error)


async def unhandled_error_handler(request: Request, _exc: Exception) -> JSONResponse:
    run_id, unit_id = _ids_from_request(request)
    error = CollectorError(
        "internal_error",
        "The collector could not complete the request.",
        status_code=500,
        retryable=True,
        run_id=run_id,
        unit_id=unit_id,
    )
    return error_response(error)


def _ids_from_request(request: Request) -> tuple[str | None, str | None]:
    return getattr(request.state, "run_id", None), getattr(request.state, "unit_id", None)
