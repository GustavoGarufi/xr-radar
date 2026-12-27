from datetime import UTC, datetime

from app.config import get_settings


def utcnow() -> datetime:
    settings = get_settings()
    if settings.collector_clock:
        value = settings.collector_clock.replace("Z", "+00:00")
        parsed = datetime.fromisoformat(value)
        if parsed.tzinfo is None:
            parsed = parsed.replace(tzinfo=UTC)
        return parsed.astimezone(UTC)
    return datetime.now(UTC)


def isoformat(value: datetime) -> str:
    return value.astimezone(UTC).replace(microsecond=0).isoformat().replace("+00:00", "Z")
