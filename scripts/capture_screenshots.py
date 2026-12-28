#!/usr/bin/env python3
"""Capture deterministic XR Radar catalog screenshots with Playwright.

Requires a running offline demo (fixture mode, RADAR_CLOCK=2026-12-20T12:00:00Z)
and a provisioned Filament administrator. Does not enable live GitHub collection.
"""

from __future__ import annotations

import os
import sys
from pathlib import Path

from playwright.sync_api import TimeoutError as PlaywrightTimeoutError
from playwright.sync_api import sync_playwright

ROOT = Path(__file__).resolve().parents[1]
BASE = os.environ.get("RADAR_BASE_URL", "http://127.0.0.1:8080").rstrip("/")
OUT = Path(os.environ.get("RADAR_SCREENSHOT_DIR", ROOT / "docs" / "screenshots"))
ADMIN_EMAIL = os.environ.get("RADAR_ADMIN_EMAIL", "")
ADMIN_PASSWORD = os.environ.get("RADAR_ADMIN_PASSWORD", "")

PUBLIC_PAGES = [
    ("/", "overview"),
    ("/get-started", "get-started"),
    ("/projects", "directory"),
    ("/aggregations", "aggregations"),
    ("/compare", "compare"),
    ("/library", "library"),
    ("/feed", "feed"),
    ("/projects/10", "project-webxr-starter"),
    ("/projects/1", "project-ar-playground"),
]
PUBLIC_VIEWPORTS = [
    (1440, 900, "1440"),
    (768, 1024, "768"),
    (390, 844, "390"),
]
ADMIN_PAGES = [
    ("/admin", "admin-dashboard"),
    ("/admin/operations", "admin-operations"),
    ("/admin/projects", "admin-projects"),
    ("/admin/collection-runs", "admin-collection-runs"),
    ("/admin/discovery-settings", "admin-discovery-settings"),
]


def wait_ready(page) -> None:
    page.wait_for_load_state("load")
    page.wait_for_timeout(600)


def login(page, email: str, password: str) -> None:
    page.goto(BASE + "/admin/login", wait_until="load")
    page.locator("#form\\.email").fill(email)
    page.locator("#form\\.password").fill(password)
    page.locator("button[type=submit]").click()
    page.wait_for_url(lambda url: url.rstrip("/").endswith("/admin"), timeout=15000)
    wait_ready(page)


def capture_public(browser) -> None:
    for width, height, label in PUBLIC_VIEWPORTS:
        context = browser.new_context(viewport={"width": width, "height": height})
        page = context.new_page()
        for path, name in PUBLIC_PAGES:
            page.goto(BASE + path, wait_until="load")
            wait_ready(page)
            if name == "overview" and page.locator(".demo-banner").count() == 0:
                raise SystemExit("Overview is missing the demo-data banner. Run radar:demo first.")
            page.screenshot(path=str(OUT / f"{name}-{label}.png"), full_page=True)
        context.close()


def capture_admin(browser) -> None:
    if not ADMIN_EMAIL or not ADMIN_PASSWORD:
        raise SystemExit("Set RADAR_ADMIN_EMAIL and RADAR_ADMIN_PASSWORD to capture Filament screenshots.")

    for width, height, label in ((1440, 900, "1440"), (390, 844, "390")):
        context = browser.new_context(viewport={"width": width, "height": height})
        page = context.new_page()
        page.goto(BASE + "/admin/login", wait_until="load")
        wait_ready(page)
        page.screenshot(path=str(OUT / f"admin-login-{label}.png"), full_page=True)
        login(page, ADMIN_EMAIL, ADMIN_PASSWORD)
        for path, name in ADMIN_PAGES:
            page.goto(BASE + path, wait_until="load")
            wait_ready(page)
            page.screenshot(path=str(OUT / f"{name}-{label}.png"), full_page=True)
        context.close()


def main() -> int:
    OUT.mkdir(parents=True, exist_ok=True)
    with sync_playwright() as playwright:
        browser = playwright.chromium.launch(headless=True)
        try:
            capture_public(browser)
            capture_admin(browser)
        except PlaywrightTimeoutError as exc:
            raise SystemExit(f"Screenshot capture timed out: {exc}") from exc
        finally:
            browser.close()
    files = sorted(OUT.glob("*.png"))
    print(f"Wrote {len(files)} screenshots to {OUT}")
    for path in files:
        print(path.name)
    return 0


if __name__ == "__main__":
    sys.exit(main())
