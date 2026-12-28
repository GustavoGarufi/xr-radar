#!/usr/bin/env python3
"""Headless Chrome smoke test against a running XR Radar instance."""

from __future__ import annotations

import os
import subprocess
import sys
import urllib.request

def default_base_url() -> str:
    if os.environ.get("RADAR_BASE_URL"):
        return os.environ["RADAR_BASE_URL"].rstrip("/")
    port = os.environ.get("WEB_PORT", "8080")
    return f"http://127.0.0.1:{port}"


def chrome_binary() -> str:
    if os.environ.get("CHROME_BIN"):
        return os.environ["CHROME_BIN"]
    candidates = [
        "/opt/google/chrome/chrome",
        "/Applications/Google Chrome.app/Contents/MacOS/Google Chrome",
        "/Applications/Chromium.app/Contents/MacOS/Chromium",
        "google-chrome",
        "chromium",
        "chromium-browser",
    ]
    for candidate in candidates:
        if candidate.startswith("/") and os.path.exists(candidate):
            return candidate
        if not candidate.startswith("/"):
            return candidate
    return "google-chrome"


BASE = default_base_url()
CHROME = chrome_binary()


def fetch(path: str) -> str:
    with urllib.request.urlopen(BASE + path, timeout=20) as response:
        if response.status != 200:
            raise SystemExit(f"{path} returned {response.status}")
        return response.read().decode("utf-8", "replace")


def chrome_dump(path: str) -> str:
    result = subprocess.run(
        [
            CHROME,
            "--headless=new",
            "--disable-gpu",
            "--no-sandbox",
            "--user-data-dir=/tmp/xr-radar-chrome-smoke",
            "--dump-dom",
            BASE + path,
        ],
        check=True,
        capture_output=True,
        text=True,
        timeout=60,
    )
    return result.stdout


def main() -> int:
    overview = fetch("/")
    if "XR Radar" not in overview:
        raise SystemExit("Overview did not render XR Radar")
    if "Seven-day star change" not in overview:
        raise SystemExit("Overview is missing the seven-day list")
    if "Get started" not in overview or "info-tip-trigger" not in overview:
        raise SystemExit("Overview is missing Get started or info icons")
    started = fetch("/get-started")
    if "First path" not in started:
        raise SystemExit("Get started page did not render")
    directory = fetch("/projects")
    if "Projects" not in directory and "directory" not in directory.lower():
        raise SystemExit("Directory did not render")
    login = chrome_dump("/admin/login")
    if "Sign in" not in login and "Login" not in login and "email" not in login.lower():
        raise SystemExit("Admin login page did not render")
    print("Browser smoke checks passed for overview, directory and admin login.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
