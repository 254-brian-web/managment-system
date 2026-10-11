"""Deterministic member-data format checks for Laravel's bounded JSON input."""

from __future__ import annotations

import json
import re
import sys
from typing import Any

CONTRACT_VERSION = 1
MAX_INPUT_BYTES = 1_048_576
MAX_RECORDS = 5_000
MAX_FIELD_LENGTH = 20
MAX_REFERENCE = 9_223_372_036_854_775_807

RECORD_KEYS = {"record_ref", "national_id", "phone"}
TOP_LEVEL_KEYS = {"version", "records"}
NATIONAL_ID_PATTERN = re.compile(r"[0-9]{7,8}\Z")
PHONE_PATTERN = re.compile(r"(?:\+254|0)[17][0-9]{8}\Z")


class InputError(ValueError):
    """An input error with a fixed safe code; it never contains input data."""

    def __init__(self, code: str) -> None:
        self.code = code
        super().__init__(code)


def _reject_constant(_value: str) -> None:
    raise InputError("invalid_json")


def parse_input(raw: bytes) -> list[dict[str, Any]]:
    if len(raw) > MAX_INPUT_BYTES:
        raise InputError("input_too_large")

    try:
        payload = json.loads(raw, parse_constant=_reject_constant)
    except (UnicodeDecodeError, json.JSONDecodeError, RecursionError):
        raise InputError("invalid_json") from None

    if not isinstance(payload, dict) or set(payload) != TOP_LEVEL_KEYS:
        raise InputError("invalid_structure")
    if type(payload["version"]) is not int or payload["version"] != CONTRACT_VERSION:
        raise InputError("unsupported_version")

    records = payload["records"]
    if not isinstance(records, list):
        raise InputError("invalid_structure")
    if len(records) > MAX_RECORDS:
        raise InputError("too_many_records")

    seen_refs: set[int] = set()
    for record in records:
        if not isinstance(record, dict) or set(record) != RECORD_KEYS:
            raise InputError("invalid_record")

        ref = record["record_ref"]
        if type(ref) is not int or ref < 1 or ref > MAX_REFERENCE or ref in seen_refs:
            raise InputError("invalid_record")
        seen_refs.add(ref)

        for field in ("national_id", "phone"):
            value = record[field]
            if value is not None and (not isinstance(value, str) or len(value) > MAX_FIELD_LENGTH):
                raise InputError("invalid_record")

    return records


def analyze(raw: bytes) -> dict[str, Any]:
    records = parse_input(raw)
    findings: list[dict[str, Any]] = []
    national_id_count = 0
    phone_count = 0

    for record in records:
        national_id = record["national_id"]
        if national_id is not None and national_id.strip() and NATIONAL_ID_PATTERN.fullmatch(national_id) is None:
            findings.append({
                "record_ref": record["record_ref"],
                "field": "national_id",
                "code": "invalid_national_id_format",
            })
            national_id_count += 1

        phone = record["phone"]
        if phone is not None and phone.strip() and PHONE_PATTERN.fullmatch(phone) is None:
            findings.append({
                "record_ref": record["record_ref"],
                "field": "phone",
                "code": "invalid_phone_format",
            })
            phone_count += 1

    return {
        "version": CONTRACT_VERSION,
        "summary": {
            "records_analyzed": len(records),
            "finding_count": len(findings),
            "invalid_national_id_count": national_id_count,
            "invalid_phone_count": phone_count,
        },
        "findings": findings,
    }


def main() -> int:
    raw = sys.stdin.buffer.read(MAX_INPUT_BYTES + 1)

    try:
        result = analyze(raw)
    except InputError as error:
        sys.stdout.write(json.dumps({"version": CONTRACT_VERSION, "error": {"code": error.code}}) + "\n")
        sys.stderr.write(f"member-quality: {error.code}\n")
        return 2

    sys.stdout.write(json.dumps(result, separators=(",", ":"), ensure_ascii=True) + "\n")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
