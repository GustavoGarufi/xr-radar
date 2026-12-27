from datetime import date

from bs4 import BeautifulSoup

from app.errors import CollectorError


def extract_webxr_metadata(html: str, source_url: str) -> dict[str, str]:
    soup = BeautifulSoup(html, "lxml")
    header = soup.find("header")
    if header is None:
        raise CollectorError(
            "source_changed",
            "WebXR header markup was not found.",
            status_code=409,
            retryable=False,
        )
    heading = header.find("h1")
    time_el = header.find("time")
    title = heading.get_text(" ", strip=True) if heading else ""
    published = None
    if time_el is not None:
        published = time_el.get("datetime") or time_el.get_text(" ", strip=True)
    if not title or not published:
        raise CollectorError(
            "source_changed",
            "WebXR publication heading or date could not be parsed.",
            status_code=409,
            retryable=False,
        )
    try:
        published_on = date.fromisoformat(str(published)[:10]).isoformat()
    except ValueError as exc:
        raise CollectorError(
            "source_changed",
            "WebXR publication date could not be parsed.",
            status_code=409,
            retryable=False,
        ) from exc
    return {
        "title": title[:200],
        "published_on": published_on,
        "source_url": source_url,
        "publisher": "W3C",
    }
