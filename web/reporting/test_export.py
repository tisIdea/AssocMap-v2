import json
from io import BytesIO
from pathlib import Path
import subprocess
import sys
import unittest

from openpyxl import load_workbook


SCRIPT = Path(__file__).with_name("export.py")


def render(kind, rows, date_columns=None, numeric_columns=None):
    payload = {"version": "assocmap.export.v1", "format": kind,
               "scope": "Member\nGenerated: 2026-12-27", "sections": [
                   {"title": "Report", "columns": ["Name", "Amount"], "rows": rows, "date_columns": date_columns or [], "numeric_columns": numeric_columns or []},
               ]}
    return subprocess.run([sys.executable, "-I", "-B", str(SCRIPT)],
                          input=json.dumps(payload).encode(), capture_output=True, check=False)


class ExportTests(unittest.TestCase):
    def test_xlsx_preserves_values_and_literal_types(self):
        result = render("xlsx", [["=1+1", 42.5], ["+Synthetic", None]])
        self.assertEqual(result.returncode, 0)
        book = load_workbook(BytesIO(result.stdout))
        self.assertEqual(book.active.title, "Report information")
        self.assertEqual(len(book.active._images), 1)
        sheet = book["Report"]
        self.assertEqual(sheet.title, "Report")
        self.assertEqual(sheet.freeze_panes, "A2")
        self.assertEqual(sheet.auto_filter.ref, "A1:B3")
        self.assertEqual(sheet["A2"].value, "=1+1")
        self.assertEqual(sheet["A2"].data_type, "s")
        self.assertEqual(sheet["B2"].value, 42.5)
        self.assertEqual(sheet["B2"].data_type, "n")
        self.assertIsNone(sheet["B3"].value)

    def test_numeric_looking_identifiers_and_formula_strings_remain_text(self):
        result = render("xlsx", [["12345678901234567890", "=1+1"], ["000123", "1.25"]], numeric_columns=[1])
        self.assertEqual(result.returncode, 0)
        sheet = load_workbook(BytesIO(result.stdout))["Report"]
        self.assertEqual((sheet["A2"].value, sheet["A2"].data_type), ("12345678901234567890", "s"))
        self.assertEqual((sheet["A3"].value, sheet["A3"].data_type), ("000123", "s"))
        self.assertEqual((sheet["B2"].value, sheet["B2"].data_type), ("=1+1", "s"))
        self.assertEqual((sheet["B3"].value, sheet["B3"].data_type), (1.25, "n"))

    def test_only_declared_dates_are_written_as_dates(self):
        result = render("xlsx", [["2026-04-12", "2026-04-12"], ["none", None]], [1])
        self.assertEqual(result.returncode, 0)
        sheet = load_workbook(BytesIO(result.stdout))["Report"]
        self.assertEqual(sheet["A2"].data_type, "s")
        self.assertTrue(sheet["B2"].is_date)
        self.assertIsNone(sheet["B3"].value)

    def test_summary_and_notes_are_in_both_formats(self):
        payload = {"version": "assocmap.export.v1", "format": "xlsx", "scope": "Scope: Member",
                   "summary": [["Verified gross (PHP)", 42000]], "notes": ["Current verified records."],
                   "sections": [{"title": "Sales", "columns": ["Amount"], "rows": [[42000]]}]}
        def generate(kind):
            payload["format"] = kind
            return subprocess.run([sys.executable, "-I", "-B", str(SCRIPT)], input=json.dumps(payload).encode(),
                                  capture_output=True, check=False)
        xlsx = generate("xlsx")
        self.assertEqual(xlsx.returncode, 0)
        sheet = load_workbook(BytesIO(xlsx.stdout))["Report information"]
        self.assertIn(("Verified gross (PHP)", 42000), list(sheet.values))
        self.assertIn(("Calculation note", "Current verified records."), list(sheet.values))
        pdf = generate("pdf")
        self.assertEqual(pdf.returncode, 0)
        self.assertIn(b"Verified gross", pdf.stdout)
        self.assertIn(b"Current verified records.", pdf.stdout)

    def test_comprehensive_report_section_limit(self):
        payload = {"version": "assocmap.export.v1", "scope": "Cebu",
                   "sections": [{"title": f"Section {n}", "columns": ["Count"], "rows": []}
                                for n in range(13)]}
        for kind in ("pdf", "xlsx"):
            payload["format"] = kind
            result = subprocess.run([sys.executable, "-I", "-B", str(SCRIPT)], input=json.dumps(payload).encode(),
                                    capture_output=True, check=False)
            self.assertEqual(result.returncode, 0)
        self.assertEqual(len(load_workbook(BytesIO(result.stdout)).worksheets), 14)

    def test_empty_reports_are_labeled(self):
        xlsx = render("xlsx", [])
        self.assertEqual(xlsx.returncode, 0)
        self.assertEqual(load_workbook(BytesIO(xlsx.stdout))["Report"]["A2"].value, "No matching records.")
        pdf = render("pdf", [])
        self.assertEqual(pdf.returncode, 0)
        self.assertIn(b"No matching records.", pdf.stdout)

    def test_invalid_rows_fail_without_artifact(self):
        for rows in ([["missing cell"]], [["Secret", {"field": 42}]]):
            result = render("xlsx", rows)
            self.assertNotEqual(result.returncode, 0)
            self.assertEqual(result.stdout, b"")
            self.assertNotIn(b"Secret", result.stderr)

    def test_large_values_are_preserved_as_text_and_safe_values_are_numeric(self):
        payload = {"version": "assocmap.export.v1", "format": "xlsx", "scope": "Scope",
                   "summary": [["Amount", "9999999999999.999"]],
                   "sections": [{"title": "Report", "columns": ["Amount"],
                                 "rows": [["9999999999999.999"], ["123.456"], [10000000000000000000000000001]],
                                 "numeric_columns": [0]}]}
        result = subprocess.run([sys.executable, "-I", "-B", str(SCRIPT)],
                                input=json.dumps(payload).encode(), capture_output=True, check=False)
        self.assertEqual(result.returncode, 0)
        book = load_workbook(BytesIO(result.stdout))
        self.assertIn(("Amount", "9999999999999.999"), list(book["Report information"].values))
        sheet = book["Report"]
        self.assertEqual((sheet["A2"].value, sheet["A2"].data_type), ("9999999999999.999", "s"))
        self.assertEqual((sheet["A3"].value, sheet["A3"].data_type), (123.456, "n"))
        self.assertEqual((sheet["A4"].value, sheet["A4"].data_type), ("10000000000000000000000000001", "s"))
        pdf = render("pdf", [["Large", "9999999999999.999"]], numeric_columns=[1])
        self.assertEqual(pdf.returncode, 0)
        self.assertIn(b"9999999999999.999", pdf.stdout)


if __name__ == "__main__":
    unittest.main()
