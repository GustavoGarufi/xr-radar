from datetime import date

from bs4 import BeautifulSoup
from bs4.element import Tag

from app.errors import CollectorError


def extract_webxr_metadata(html: str, source_url: str) -> dict[str, str]:
    soup = BeautifulSoup(html, "lxml")
    root = _publication_root(soup)
    if root is None:
        raise CollectorError(
            "source_changed",
            "WebXR header markup was not found.",
            status_code=409,
            retryable=False,
        )
    heading = root.find("h1")
    time_el = _publication_time(root)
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


def _publication_root(soup: BeautifulSoup) -> Tag | None:
    header = soup.find("header")
    if isinstance(header, Tag):
        return header
    head = soup.find("div", class_="head")
    if isinstance(head, Tag):
        return head
    return None


def _publication_time(root: Tag) -> Tag | None:
    state = root.find(id="w3c-state")
    if isinstance(state, Tag):
        timed = state.find("time")
        if isinstance(timed, Tag):
            return timed
    updated = root.find("time", class_="dt-updated")
    if isinstance(updated, Tag):
        return updated
    timed = root.find("time")
    return timed if isinstance(timed, Tag) else None
