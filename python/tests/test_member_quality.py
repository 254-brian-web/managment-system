from __future__ import annotations

import io
import json
import unittest
from unittest.mock import patch

from python import member_quality


def encode(records: object, version: int = 1) -> bytes:
    return json.dumps({"version": version, "records": records}).encode("utf-8")


class MemberQualityTest(unittest.TestCase):
    def test_valid_records_produce_no_findings(self) -> None:
        result = member_quality.analyze(encode([
            {"record_ref": 1, "national_id": "12345678", "phone": "0712345678"},
            {"record_ref": 2, "national_id": "1234567", "phone": "+254112345678"},
        ]))

        self.assertEqual({
            "version": 1,
            "summary": {
                "records_analyzed": 2,
                "finding_count": 0,
                "invalid_national_id_count": 0,
                "invalid_phone_count": 0,
            },
            "findings": [],
        }, result)

    def test_missing_values_are_left_to_laravels_existing_incomplete_report(self) -> None:
        result = member_quality.analyze(encode([
            {"record_ref": 1, "national_id": None, "phone": ""},
            {"record_ref": 2, "national_id": "  ", "phone": None},
        ]))

        self.assertEqual(2, result["summary"]["records_analyzed"])
        self.assertEqual([], result["findings"])

    def test_malformed_identifiers_and_phones_return_safe_field_findings(self) -> None:
        result = member_quality.analyze(encode([
            {"record_ref": 10, "national_id": "ID-123456", "phone": "0712345678"},
            {"record_ref": 11, "national_id": "12345678", "phone": "071234567"},
        ]))

        self.assertEqual([
            {"record_ref": 10, "field": "national_id", "code": "invalid_national_id_format"},
            {"record_ref": 11, "field": "phone", "code": "invalid_phone_format"},
        ], result["findings"])
        self.assertEqual(1, result["summary"]["invalid_national_id_count"])
        self.assertEqual(1, result["summary"]["invalid_phone_count"])

    def test_empty_input_has_zero_counts(self) -> None:
        result = member_quality.analyze(encode([]))
        self.assertEqual(0, result["summary"]["records_analyzed"])
        self.assertEqual([], result["findings"])

    def test_invalid_json_and_invalid_structures_have_safe_error_codes(self) -> None:
        for raw, expected_code in (
            (b"{broken", "invalid_json"),
            (b"[]", "invalid_structure"),
            (encode({}, version=2), "unsupported_version"),
            (encode([{"record_ref": 1, "national_id": "1", "phone": None, "extra": "x"}]), "invalid_record"),
        ):
            with self.subTest(expected_code=expected_code):
                with self.assertRaises(member_quality.InputError) as caught:
                    member_quality.analyze(raw)
                self.assertEqual(expected_code, caught.exception.code)

    def test_formula_like_and_malicious_text_are_data_not_code(self) -> None:
        raw = encode([{
            "record_ref": 1,
            "national_id": "=__import__('x')",
            "phone": "@SUM(1,1)",
        }])

        result = member_quality.analyze(raw)
        serialized = json.dumps(result)
        self.assertEqual(2, result["summary"]["finding_count"])
        self.assertNotIn("__import__", serialized)
        self.assertNotIn("exec", serialized)
        self.assertNotIn("@SUM", serialized)

    def test_sensitive_values_are_never_returned(self) -> None:
        result = member_quality.analyze(encode([{
            "record_ref": 7, "national_id": "secret-id", "phone": "secret-phone",
        }]))
        serialized = json.dumps(result)
        self.assertNotIn("secret-id", serialized)
        self.assertNotIn("secret-phone", serialized)
        self.assertEqual({"record_ref", "field", "code"}, set(result["findings"][0]))

    def test_output_is_deterministic(self) -> None:
        raw = encode([
            {"record_ref": 3, "national_id": "bad", "phone": "bad"},
            {"record_ref": 4, "national_id": "12345678", "phone": "bad"},
        ])
        self.assertEqual(member_quality.analyze(raw), member_quality.analyze(raw))

    def test_input_byte_record_count_and_field_limits(self) -> None:
        with self.assertRaisesRegex(member_quality.InputError, "input_too_large"):
            member_quality.analyze(b" " * (member_quality.MAX_INPUT_BYTES + 1))

        too_many = [
            {"record_ref": ref, "national_id": None, "phone": None}
            for ref in range(1, member_quality.MAX_RECORDS + 2)
        ]
        with self.assertRaisesRegex(member_quality.InputError, "too_many_records"):
            member_quality.analyze(encode(too_many))

        with self.assertRaisesRegex(member_quality.InputError, "invalid_record"):
            member_quality.analyze(encode([
                {"record_ref": 1, "national_id": "1" * 21, "phone": None},
            ]))

    def test_main_writes_json_to_stdout_and_diagnostics_to_stderr(self) -> None:
        stdin = io.BytesIO(b"{bad")
        stdout = io.StringIO()
        stderr = io.StringIO()

        with patch.object(member_quality.sys, "stdin", type("Input", (), {"buffer": stdin})()):
            with patch.object(member_quality.sys, "stdout", stdout), patch.object(member_quality.sys, "stderr", stderr):
                exit_code = member_quality.main()

        self.assertEqual(2, exit_code)
        self.assertEqual({"version": 1, "error": {"code": "invalid_json"}}, json.loads(stdout.getvalue()))
        self.assertNotIn("{bad", stderr.getvalue())


if __name__ == "__main__":
    unittest.main()
