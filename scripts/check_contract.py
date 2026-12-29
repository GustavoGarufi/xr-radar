#!/usr/bin/env python3
"""Validate the checked-in collector contract against FastAPI's generated schema."""

from __future__ import annotations

import json
import sys
from pathlib import Path
from typing import Any

ROOT = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(ROOT / "collector"))

from app.main import app  # noqa: E402

CHECKED_IN = json.loads((ROOT / "contracts" / "collector.openapi.json").read_text())
GENERATED = app.openapi()

REQUIRED_PATHS = ["/health", "/v1/search", "/v1/repository", "/v1/languages", "/v1/releases", "/v1/issues", "/v1/issue-list", "/v1/forks", "/v1/pulls", "/v1/community-profile", "/v1/compatibility", "/v1/readme", "/v1/contributors", "/v1/account", "/v1/account-repositories", "/v1/webxr"]
COLLECTION_PATHS = [path for path in REQUIRED_PATHS if path != "/health"]
IGNORED_GENERATED_SCHEMAS = {"HTTPValidationError", "ValidationError"}
SCHEMA_KEYS = (
    "HealthResponse",
    "SearchRequest",
    "SearchResponse",
    "RejectedSearchRecord",
    "RepositoryRequest",
    "RepositoryResponse",
    "LanguagesRequest",
    "LanguagesResponse",
    "LanguageRecord",
    "ReleasesRequest",
    "ReleasesResponse",
    "IssuesRequest",
    "IssuesResponse",
    "IssueListRequest",
    "IssueListResponse",
    "IssueRecord",
    "ForksRequest",
    "ForksResponse",
    "ForkRecord",
    "PullsRequest",
    "PullsResponse",
    "PullRecord",
    "ReviewRecord",
    "AccountRef",
    "CommunityProfileRequest",
    "CommunityProfileResponse",
    "CompatibilityRequest",
    "CompatibilityResponse",
    "CompatibilityFact",
    "CompatibilitySource",
    "ReadmeRequest",
    "ReadmeResponse",
    "ContributorsRequest",
    "ContributorsResponse",
    "ContributorRecord",
    "AccountRequest",
    "AccountResponse",
    "AccountRepositoriesRequest",
    "AccountRepositoriesResponse",
    "WebxrRequest",
    "WebxrResponse",
    "RepositoryRecord",
    "ReleaseRecord",
    "Quota",
)


def resolve(schema: dict[str, Any] | None, document: dict[str, Any], seen: set[str] | None = None) -> dict[str, Any]:
    if not schema:
        return {}
    seen = seen or set()
    ref = schema.get("$ref")
    if isinstance(ref, str):
        if ref in seen:
            return {}
        seen.add(ref)
        node: Any = document
        for part in ref.lstrip("#/").split("/"):
            node = node[part]
        merged = dict(node)
        merged.update({key: value for key, value in schema.items() if key != "$ref"})
        return resolve(merged, document, seen)
    resolved = dict(schema)
    for key in ("anyOf", "oneOf"):
        if key in resolved:
            resolved[key] = [resolve(option, document, set(seen)) if isinstance(option, dict) else option for option in resolved[key]]
    if isinstance(resolved.get("items"), dict):
        resolved["items"] = resolve(resolved["items"], document, set(seen))
    return resolved


def normalize_number(value: Any) -> Any:
    if isinstance(value, float) and value.is_integer():
        return int(value)
    return value


def type_set(schema: dict[str, Any]) -> set[str]:
    types: set[str] = set()
    raw = schema.get("type")
    if isinstance(raw, list):
        types.update(str(item) for item in raw)
    elif isinstance(raw, str):
        types.add(raw)
    for key in ("anyOf", "oneOf"):
        for option in schema.get(key, []):
            if isinstance(option, dict):
                types.update(type_set(option))
    if schema.get("$ref"):
        types.add("ref")
    return types


def collect_constraints(schema: dict[str, Any]) -> dict[str, Any]:
    constraints: dict[str, Any] = {}
    for key in ("enum", "pattern", "format", "minLength", "maxLength", "minimum", "maximum", "minItems", "maxItems"):
        if key in schema:
            constraints[key] = schema[key]
    for key in ("anyOf", "oneOf"):
        for option in schema.get(key, []):
            if isinstance(option, dict) and option.get("type") != "null":
                nested = collect_constraints(option)
                for nested_key, nested_value in nested.items():
                    constraints.setdefault(nested_key, nested_value)
    if "minimum" in constraints:
        constraints["minimum"] = normalize_number(constraints["minimum"])
    if "maximum" in constraints:
        constraints["maximum"] = normalize_number(constraints["maximum"])
    return constraints


def schema_ref_name(schema: dict[str, Any] | None) -> str | None:
    if not schema:
        return None
    ref = schema.get("$ref")
    if isinstance(ref, str):
        return ref.rsplit("/", 1)[-1]
    return None


def operation_schema_name(operation: dict[str, Any], location: str) -> str | None:
    if location == "request":
        content = operation.get("requestBody", {}).get("content", {}).get("application/json", {})
        return schema_ref_name(content.get("schema"))
    content = operation.get("responses", {}).get("200", {}).get("content", {}).get("application/json", {})
    return schema_ref_name(content.get("schema"))


def compare_schema(name: str, checked: dict[str, Any], generated: dict[str, Any], errors: list[str]) -> None:
    checked_props = checked.get("properties") or {}
    generated_props = generated.get("properties") or {}
    if set(checked_props) != set(generated_props):
        missing = sorted(set(checked_props) - set(generated_props))
        extra = sorted(set(generated_props) - set(checked_props))
        if missing:
            errors.append(f"{name} generated schema is missing properties: {', '.join(missing)}")
        if extra:
            errors.append(f"{name} generated schema has extra properties: {', '.join(extra)}")

    checked_required = set(checked.get("required") or [])
    generated_required = set(generated.get("required") or [])
    for field in sorted(checked_required):
        generated_field = generated_props.get(field) or {}
        if field not in generated_props:
            errors.append(f"{name}.{field} is required in the checked-in contract but missing in FastAPI")
        elif field not in generated_required and "default" not in generated_field and generated_field.get("default") is None:
            # FastAPI omits required for fields that have defaults, including explicit null defaults.
            if not any(option.get("type") == "null" for option in generated_field.get("anyOf", []) if isinstance(option, dict)):
                errors.append(f"{name}.{field} is required in the checked-in contract but optional in FastAPI")
    unexpected_required = generated_required - checked_required
    if unexpected_required:
        errors.append(
            f"{name} FastAPI requires fields that the checked-in contract treats as optional: "
            + ", ".join(sorted(unexpected_required))
        )

    if checked.get("additionalProperties") is False and generated.get("additionalProperties") is not False:
        errors.append(f"{name} FastAPI schema allows additional properties")

    for field, checked_field in checked_props.items():
        generated_field = generated_props.get(field)
        if not isinstance(generated_field, dict):
            continue
        checked_resolved = resolve(checked_field, CHECKED_IN)
        generated_resolved = resolve(generated_field, GENERATED)
        checked_types = type_set(checked_resolved)
        generated_types = type_set(generated_resolved)
        checked_ref = schema_ref_name(checked_field)
        generated_ref = schema_ref_name(generated_field)
        if checked_ref and generated_ref and checked_ref != generated_ref:
            errors.append(f"{name}.{field} references {checked_ref} in the contract and {generated_ref} in FastAPI")
        elif checked_types and generated_types:
            comparable_checked = checked_types - {"null"}
            comparable_generated = generated_types - {"null"}
            if comparable_checked and comparable_generated and comparable_checked != comparable_generated:
                errors.append(
                    f"{name}.{field} type mismatch: contract {sorted(checked_types)} vs FastAPI {sorted(generated_types)}"
                )
        checked_constraints = collect_constraints(checked_resolved)
        generated_constraints = collect_constraints(generated_resolved)
        for key, value in checked_constraints.items():
            generated_value = generated_constraints.get(key)
            if generated_value is None:
                continue
            if key == "enum":
                if set(value) != set(generated_value):
                    errors.append(f"{name}.{field} enum mismatch: contract {value} vs FastAPI {generated_value}")
            elif normalize_number(value) != normalize_number(generated_value):
                errors.append(f"{name}.{field} {key} mismatch: contract {value} vs FastAPI {generated_value}")
        if "items" in checked_resolved or "items" in generated_resolved:
            checked_item_ref = schema_ref_name(checked_resolved.get("items") if isinstance(checked_resolved.get("items"), dict) else None)
            generated_item_ref = schema_ref_name(
                generated_resolved.get("items") if isinstance(generated_resolved.get("items"), dict) else None
            )
            if checked_item_ref and generated_item_ref and checked_item_ref != generated_item_ref:
                errors.append(f"{name}.{field} item schema mismatch: {checked_item_ref} vs {generated_item_ref}")


def main() -> int:
    errors: list[str] = []
    if CHECKED_IN.get("info", {}).get("version") != "1.0.0":
        errors.append("Checked-in contract version must be 1.0.0")
    if GENERATED.get("info", {}).get("version") != CHECKED_IN.get("info", {}).get("version"):
        errors.append("FastAPI OpenAPI version does not match the checked-in contract")

    checked_paths = CHECKED_IN.get("paths", {})
    generated_paths = GENERATED.get("paths", {})
    for path in REQUIRED_PATHS:
        if path not in checked_paths:
            errors.append(f"Checked-in contract is missing {path}")
        if path not in generated_paths:
            errors.append(f"Generated contract is missing {path}")

    extra_generated = sorted(set(generated_paths) - set(REQUIRED_PATHS) - {"/openapi.json"})
    if extra_generated:
        errors.append("Generated contract has unexpected paths: " + ", ".join(extra_generated))

    for path in COLLECTION_PATHS:
        checked_op = (checked_paths.get(path) or {}).get("post")
        generated_op = (generated_paths.get(path) or {}).get("post")
        if not checked_op:
            errors.append(f"Checked-in contract is missing POST {path}")
            continue
        if not generated_op:
            errors.append(f"Generated contract is missing POST {path}")
            continue
        checked_request = operation_schema_name(checked_op, "request")
        generated_request = operation_schema_name(generated_op, "request")
        if checked_request != generated_request:
            errors.append(f"{path} request schema mismatch: contract {checked_request} vs FastAPI {generated_request}")
        checked_response = operation_schema_name(checked_op, "response")
        generated_response = operation_schema_name(generated_op, "response")
        if checked_response != generated_response:
            errors.append(f"{path} response schema mismatch: contract {checked_response} vs FastAPI {generated_response}")

    health_checked = operation_schema_name((checked_paths.get("/health") or {}).get("get") or {}, "response")
    health_generated = operation_schema_name((generated_paths.get("/health") or {}).get("get") or {}, "response")
    if health_checked != health_generated:
        errors.append(f"/health response schema mismatch: contract {health_checked} vs FastAPI {health_generated}")

    checked_schemas = CHECKED_IN.get("components", {}).get("schemas", {})
    generated_schemas = GENERATED.get("components", {}).get("schemas", {})
    for name in SCHEMA_KEYS:
        if name not in checked_schemas:
            errors.append(f"Checked-in contract is missing schema {name}")
            continue
        if name not in generated_schemas:
            errors.append(f"Generated contract is missing schema {name}")
            continue
        compare_schema(name, checked_schemas[name], generated_schemas[name], errors)

    unexpected_checked = sorted(set(checked_schemas) - set(SCHEMA_KEYS) - {"Uuid", "UtcDateTime", "ExternalId", "TopicSlug", "SearchMode", "Visibility", "ErrorCode", "ErrorEnvelope"})
    if unexpected_checked:
        errors.append("Checked-in contract has unexpected schemas: " + ", ".join(unexpected_checked))

    extra_generated_schemas = sorted(set(generated_schemas) - set(checked_schemas) - IGNORED_GENERATED_SCHEMAS)
    if extra_generated_schemas:
        errors.append("Generated contract has unexpected schemas: " + ", ".join(extra_generated_schemas))

    issues_request = checked_schemas.get("IssuesRequest") or {}
    issues_required = set(issues_request.get("required") or [])
    if "external_id" not in issues_required:
        errors.append("IssuesRequest must require external_id")
    if "full_name" in issues_required:
        errors.append("IssuesRequest must not require full_name; identity is resolved from external_id")
    generated_issues = generated_schemas.get("IssuesRequest") or {}
    if "external_id" not in set(generated_issues.get("required") or []):
        errors.append("FastAPI IssuesRequest must require external_id")
    if "full_name" in set(generated_issues.get("required") or []):
        errors.append("FastAPI IssuesRequest must not require full_name")

    languages_request = checked_schemas.get("LanguagesRequest") or {}
    if "external_id" not in set(languages_request.get("required") or []):
        errors.append("LanguagesRequest must require external_id")

    generated_search = generated_paths.get("/v1/search", {}).get("post", {})
    if "post" not in generated_paths.get("/v1/search", {}):
        errors.append("Generated search operation is missing")
    elif "401" not in generated_search.get("responses", {}) and "4XX" not in generated_search.get("responses", {}):
        if "post" not in generated_paths.get("/v1/search", {}):
            errors.append("Generated search operation is missing")

    if errors:
        print("\n".join(errors))
        return 1
    print("Contract paths and schemas match the checked-in OpenAPI and FastAPI schema.")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
