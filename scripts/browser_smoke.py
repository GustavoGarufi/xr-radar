#!/usr/bin/env python3
"""Headless Chrome smoke test against a running XR Radar instance."""

from __future__ import annotations

import os
import subprocess
import sys
import urllib.error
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
    nav_start = overview.find('aria-label="Primary"')
    nav_end = overview.find("</nav>", nav_start)
    nav = overview[nav_start:nav_end] if nav_start != -1 and nav_end != -1 else ""
    expected_nav = ["Overview", "Directory", "Projects", "Accounts", "Contribute", "Emerging", "Analytics", "Library"]
    positions = [nav.find(label) for label in expected_nav]
    if any(position < 0 for position in positions) or positions != sorted(positions):
        raise SystemExit("Primary navigation order is wrong")
    if ">Compare</a>" in nav or ">Feed</a>" in nav or ">Aggregations</a>" in nav:
        raise SystemExit("Primary navigation still has a retired standalone item")
    if "Get started" not in nav:
        raise SystemExit("Primary navigation is missing Get started")
    if "Admin" in nav:
        raise SystemExit("Primary navigation still shows Admin to unauthenticated visitors")
    if "data-compare-drawer" not in overview:
        raise SystemExit("Overview is missing the comparison drawer")
    if ">API</a>" in nav:
        raise SystemExit("Primary navigation still has an API link")
    started = fetch("/get-started")
    if "First path" not in started or "<h1>Get started</h1>" not in started:
        raise SystemExit("Get started page did not render")
    if "Open the API" in started:
        raise SystemExit("Get started still links to the API")
    directory = fetch("/projects")
    if "Projects" not in directory and "directory" not in directory.lower():
        raise SystemExit("Directory did not render")
    spider = fetch("/projects?q=spider")
    if "Directory" not in spider:
        raise SystemExit("Directory search did not render")
    accounts = fetch("/accounts")
    if "Accounts" not in accounts or "Community participation" not in accounts and "No accounts match these filters." not in accounts:
        raise SystemExit("Account directory did not render")
    spider_accounts = fetch("/accounts?q=spider")
    spider_accounts_upper = fetch("/accounts?q=SPIDER")
    spider_empty = "No accounts match these filters." in spider_accounts
    spider_upper_empty = "No accounts match these filters." in spider_accounts_upper
    if spider_empty != spider_upper_empty:
        raise SystemExit("Account search did not stay case-insensitive")
    empty_accounts = fetch("/accounts?q=zzzxnotanaccount")
    if "No accounts match these filters." not in empty_accounts:
        raise SystemExit("Empty account search did not render")
    emerging = fetch("/emerging")
    if "Emerging projects" not in emerging or "operator-tracked creators" not in emerging:
        raise SystemExit("Emerging page did not render")
    if "Emerging projects" not in overview or "New from established XR contributors" not in overview:
        raise SystemExit("Overview is missing emerging sections")
    aggregations = fetch("/aggregations")
    if "Analytics" not in aggregations or "Language trends" not in aggregations or "Category trends" not in aggregations:
        raise SystemExit("Analytics is missing trend series")
    if "Absolute growth" not in aggregations or "Proportional share" not in aggregations:
        raise SystemExit("Analytics is missing separate trend series")
    compare = fetch("/compare")
    if "Compare" not in compare or "Project IDs" not in compare:
        raise SystemExit("Compare page did not render")
    library = fetch("/library")
    if "Library" not in library or "Clearing site data deletes this local library" not in library:
        raise SystemExit("Library page did not render")
    feed = fetch("/feed")
    if "Feed" not in feed or "does not call GitHub" not in feed:
        raise SystemExit("Feed tab did not render")
    library_feed = fetch("/library?tab=feed")
    if "does not call GitHub" not in library_feed:
        raise SystemExit("Library feed tab did not render")
    if "Follow" not in started and "creator Follow" not in started:
        raise SystemExit("Get started is missing creator follow help")
    project_html = ""
    try:
        import json
        import urllib.request as request
        payload = json.loads(request.urlopen(BASE + "/api/v1/projects?per_page=1", timeout=20).read().decode("utf-8"))
        first = (payload.get("data") or [None])[0]
        if first and first.get("id"):
            project_html = fetch("/projects/" + str(first["id"]))
            if "Maintainers and commit contributors" not in project_html:
                raise SystemExit("Project page is missing the contributor list")
            if "Related through shared owners" not in project_html or "Related through shared contributors" not in project_html:
                raise SystemExit("Project page is missing related edges")
            if "data-compare-toggle" not in project_html:
                raise SystemExit("Project page is missing the comparison button")
            if "Language mix" not in project_html:
                raise SystemExit("Project overview tab is missing language mix")
            compare_html = fetch("/compare?ids=" + str(first["id"]))
            if first.get("full_name") and first["full_name"] not in compare_html:
                raise SystemExit("Compare page did not show the visible project")
            if "Documented compatibility" not in compare_html:
                raise SystemExit("Compare page is missing documented compatibility")
            if "Community file share" not in compare_html:
                raise SystemExit("Compare page is missing stored health signals")
            if "language-badge" not in compare_html and first.get("display_languages"):
                raise SystemExit("Compare page is missing language badge links")
            if first.get("owner_account_id") and ("/accounts/" + str(first["owner_account_id"])) not in compare_html:
                raise SystemExit("Compare page is missing the owner account link")
            if "Top contributors" not in compare_html:
                raise SystemExit("Compare page is missing stored contributors")
            table_html = fetch("/compare/table?ids=" + str(first["id"]))
            if "Compared projects" not in table_html or "Top contributors" not in table_html:
                raise SystemExit("Shared compare table did not render")
            if "quality_score" in compare_html:
                raise SystemExit("Compare page added a quality score")
            if "Documented compatibility" in project_html:
                raise SystemExit("Project overview tab still shows the health compatibility panel")
            issues_html = fetch("/projects/" + str(first["id"]) + "?tab=issues")
            if "Contribution opportunities" not in issues_html:
                raise SystemExit("Project issues tab did not render")
            if "Language mix" in issues_html:
                raise SystemExit("Project issues tab still shows the overview language panel")
            pulls_html = fetch("/projects/" + str(first["id"]) + "?tab=pulls")
            if "Stored pull requests" not in pulls_html:
                raise SystemExit("Project pull request tab did not render")
            health_html = fetch("/projects/" + str(first["id"]) + "?tab=health")
            if "Project health" not in health_html:
                raise SystemExit("Project health tab did not render")
            if "Documented compatibility" not in health_html:
                raise SystemExit("Project health tab is missing documented compatibility")
            search_html = fetch("/compare/search?q=" + str(first["id"]))
            if str(first["id"]) not in search_html:
                raise SystemExit("Compare search did not find the catalog ID")
            if first.get("owner_account_id"):
                account_html = fetch("/accounts/" + str(first["owner_account_id"]))
                if "Owned repositories" not in account_html:
                    raise SystemExit("Account page did not render")
                if "Participation" not in account_html:
                    raise SystemExit("Account page is missing participation")
                if "Developer network" not in account_html or "Accessible relationship list" not in account_html:
                    raise SystemExit("Account page is missing the relationship graph")
                if "Reset filters" not in account_html or "Relationship types" not in account_html:
                    raise SystemExit("Account page is missing relationship filters")
                network = fetch("/accounts/" + str(first["owner_account_id"]) + "/network?degree=1")
                if "available_types" not in network or "filters" not in network:
                    raise SystemExit("Account network endpoint did not return stored relationship scores")
                if '"edges":[{' in network.replace(" ", "") and "component_scores" not in network:
                    raise SystemExit("Account network endpoint omitted relationship component scores")
    except SystemExit:
        raise
    except Exception as exc:
        raise SystemExit("Account or project smoke failed: " + str(exc))
    login = chrome_dump("/admin/login")
    if "Sign in" not in login and "Login" not in login and "email" not in login.lower():
        raise SystemExit("Admin login page did not render")
    operations = chrome_dump("/admin/operations")
    if "Sign in" not in operations and "Login" not in operations and "email" not in operations.lower():
        raise SystemExit("Admin operations did not stay behind login")
    candidates = chrome_dump("/admin/discovery-candidates")
    if "Sign in" not in candidates and "Login" not in candidates and "email" not in candidates.lower():
        raise SystemExit("Admin candidate browser did not stay behind login")
    tracked = chrome_dump("/admin/tracked-creators")
    if "Sign in" not in tracked and "Login" not in tracked and "email" not in tracked.lower():
        raise SystemExit("Admin tracked creators did not stay behind login")
    print("Browser smoke checks passed for overview, directory, accounts, emerging, related, compare, library, feed, aggregations, project tabs, account, admin login and admin operations.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
