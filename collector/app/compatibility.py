from __future__ import annotations

import base64
import re
from typing import Any

MAX_DECODED_BYTES = 200_000
EXCERPT_RADIUS = 80
EXCERPT_MAX = 240

MANIFEST_PATHS = (
    "package.json",
    "Packages/manifest.json",
    "Cargo.toml",
    "pyproject.toml",
    "ProjectSettings/ProjectVersion.txt",
)

# Documented names only. Absence is "not documented here", never "incompatible".
FACT_PATTERNS: tuple[tuple[str, str, str, re.Pattern[str]], ...] = (
    ("engine", "unity", "Unity", re.compile(r"\bUnity\b", re.IGNORECASE)),
    ("engine", "unreal", "Unreal Engine", re.compile(r"\bUnreal(?: Engine)?\b", re.IGNORECASE)),
    ("engine", "godot", "Godot", re.compile(r"\bGodot\b", re.IGNORECASE)),
    ("engine", "threejs", "Three.js", re.compile(r"\bThree\.js\b", re.IGNORECASE)),
    ("engine", "babylonjs", "Babylon.js", re.compile(r"\bBabylon\.js\b", re.IGNORECASE)),
    ("engine", "aframe", "A-Frame", re.compile(r"\bA-Frame\b", re.IGNORECASE)),
    ("engine", "playcanvas", "PlayCanvas", re.compile(r"\bPlayCanvas\b", re.IGNORECASE)),
    ("runtime", "webxr", "WebXR", re.compile(r"\bWebXR\b", re.IGNORECASE)),
    ("runtime", "openxr", "OpenXR", re.compile(r"\bOpenXR\b", re.IGNORECASE)),
    ("runtime", "openvr", "OpenVR", re.compile(r"\bOpenVR\b", re.IGNORECASE)),
    ("runtime", "steamvr", "SteamVR", re.compile(r"\bSteamVR\b", re.IGNORECASE)),
    ("runtime", "webgl", "WebGL", re.compile(r"\bWebGL\b", re.IGNORECASE)),
    ("device", "meta-quest", "Meta Quest", re.compile(r"\bMeta Quest\b", re.IGNORECASE)),
    ("device", "quest-3", "Quest 3", re.compile(r"\bQuest 3S?\b", re.IGNORECASE)),
    ("device", "quest-2", "Quest 2", re.compile(r"\bQuest 2\b", re.IGNORECASE)),
    ("device", "quest-pro", "Quest Pro", re.compile(r"\bQuest Pro\b", re.IGNORECASE)),
    ("device", "vision-pro", "Apple Vision Pro", re.compile(r"\b(?:Apple )?Vision Pro\b", re.IGNORECASE)),
    ("device", "hololens", "HoloLens", re.compile(r"\bHoloLens(?: 2)?\b", re.IGNORECASE)),
    ("device", "pico", "Pico", re.compile(r"\bPico(?: 4| Neo)?\b", re.IGNORECASE)),
    ("device", "htc-vive", "HTC Vive", re.compile(r"\b(?:HTC )?Vive\b", re.IGNORECASE)),
    ("device", "valve-index", "Valve Index", re.compile(r"\bValve Index\b", re.IGNORECASE)),
    ("device", "magic-leap", "Magic Leap", re.compile(r"\bMagic Leap\b", re.IGNORECASE)),
    ("platform", "arkit", "ARKit", re.compile(r"\bARKit\b", re.IGNORECASE)),
    ("platform", "arcore", "ARCore", re.compile(r"\bARCore\b", re.IGNORECASE)),
)


def decode_github_file(payload: Any) -> str | None:
    if not isinstance(payload, dict):
        return None
    if payload.get("type") not in {None, "file"}:
        return None
    encoding = payload.get("encoding")
    content = payload.get("content")
    if encoding == "base64" and isinstance(content, str):
        try:
            raw = base64.b64decode(content, validate=False)
        except (ValueError, TypeError):
            return None
        if len(raw) > MAX_DECODED_BYTES:
            raw = raw[:MAX_DECODED_BYTES]
        return raw.decode("utf-8", "replace")
    if encoding in {None, "utf-8", "none"} and isinstance(content, str) and content:
        return content[:MAX_DECODED_BYTES]
    return None


def mentioned_manifest(text: str) -> str | None:
    lowered = text.lower()
    for path in MANIFEST_PATHS:
        if path.lower() in lowered:
            return path
    return None


def excerpt_around(text: str, start: int, end: int) -> str:
    left = max(0, start - EXCERPT_RADIUS)
    right = min(len(text), end + EXCERPT_RADIUS)
    snippet = " ".join(text[left:right].split())
    if left > 0:
        snippet = "…" + snippet
    if right < len(text):
        snippet = snippet + "…"
    return snippet[:EXCERPT_MAX]


def extract_facts(text: str, source_path: str, source_url: str, observed_at: str) -> list[dict[str, str]]:
    facts: list[dict[str, str]] = []
    seen: set[tuple[str, str, str]] = set()
    for kind, normalized, display, pattern in FACT_PATTERNS:
        match = pattern.search(text)
        if match is None:
            continue
        key = (kind, normalized, source_path)
        if key in seen:
            continue
        seen.add(key)
        facts.append(
            {
                "fact_kind": kind,
                "normalized_value": normalized,
                "display_value": display,
                "source_path": source_path,
                "source_url": source_url,
                "excerpt": excerpt_around(text, match.start(), match.end()),
                "observed_at": observed_at,
            }
        )
    return facts


def source_record(path: str, url: str, text: str, observed_at: str) -> dict[str, str]:
    excerpt = " ".join(text.split())[:EXCERPT_MAX]
    return {
        "path": path,
        "url": url,
        "excerpt": excerpt,
        "observed_at": observed_at,
    }
