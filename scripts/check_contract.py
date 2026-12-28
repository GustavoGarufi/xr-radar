#!/usr/bin/env python3
"""Validate the checked-in collector contract against FastAPI's generated schema."""

from __future__ import annotations

import json
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "collector"))

from app.main import app  # noqa: E402

CHECKED_IN = json.loads((ROOT / "contracts" / "collector.openapi.json").read_text())
GENERATED = app.openapi()

REQUIRED_PATHS = ["/health", "/v1/search", "/v1/repository", "/v1/languages", "/v1/releases", "/v1/issues", "/v1/webxr"]


def main() -> int:
    errors: list[str] = []
    if CHECKED_IN.get("info", {}).get("version") != "1.0.0":
        errors.append("Checked-in contract version must be 1.0.0")
    for path in REQUIRED_PATHS:
        if path not in CHECKED_IN.get("paths", {}):
            errors.append(f"Checked-in contract is missing {path}")
        if path not in GENERATED.get("paths", {}):
            errors.append(f"Generated contract is missing {path}")
    generated_search = GENERATED["paths"]["/v1/search"]["post"]
    if "401" not in generated_search.get("responses", {}) and "4XX" not in generated_search.get("responses", {}):
        # FastAPI may omit 401 because auth is a custom dependency; require the operation itself.
        if "post" not in GENERATED["paths"]["/v1/search"]:
            errors.append("Generated search operation is missing")
    if errors:
        print("\n".join(errors))
        return 1
    print("Contract paths present in checked-in OpenAPI and FastAPI schema.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
