from __future__ import annotations

import time
from collections import deque
from threading import Lock
from typing import Callable

from app.errors import CollectorError

# Stay strictly under GitHub's authenticated search limit of 30 requests/minute.
SEARCH_REQUESTS_PER_MINUTE = 29
WINDOW_SECONDS = 60.0
MAX_INLINE_WAIT_SECONDS = 2.5


class SearchPacer:
    def __init__(
        self,
        *,
        max_per_minute: int = SEARCH_REQUESTS_PER_MINUTE,
        clock: Callable[[], float] | None = None,
        sleeper: Callable[[float], None] | None = None,
        max_inline_wait_seconds: float = MAX_INLINE_WAIT_SECONDS,
    ) -> None:
        self.max_per_minute = max_per_minute
        self.clock = clock or time.monotonic
        self.sleeper = sleeper or time.sleep
        self.max_inline_wait_seconds = max_inline_wait_seconds
        self._stamps: deque[float] = deque()
        self._lock = Lock()

    def reset(self) -> None:
        with self._lock:
            self._stamps.clear()

    def wait(self) -> None:
        with self._lock:
            now = self.clock()
            self._drop_expired(now)
            if len(self._stamps) >= self.max_per_minute:
                wait_until = self._stamps[0] + WINDOW_SECONDS
                delay = max(wait_until - now, 0.0)
                if delay > self.max_inline_wait_seconds:
                    raise CollectorError(
                        "rate_limited",
                        "Authenticated GitHub search is paced under 30 requests per minute.",
                        status_code=429,
                        retryable=True,
                        retry_after_seconds=max(int(delay) + 1, 1),
                        quota_resource="search",
                    )
                if delay > 0:
                    self.sleeper(delay)
                    now = self.clock()
                    self._drop_expired(now)
            self._stamps.append(now)

    def _drop_expired(self, now: float) -> None:
        cutoff = now - WINDOW_SECONDS
        while self._stamps and self._stamps[0] <= cutoff:
            self._stamps.popleft()


_PACER = SearchPacer()


def search_pacer() -> SearchPacer:
    return _PACER


def reset_search_pacer() -> None:
    _PACER.reset()
