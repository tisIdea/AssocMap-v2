"""Render only canonical local-preview tables supplied on stdin."""

from datetime import date
from decimal import Decimal
from io import BytesIO
import json
import math
import os
from pathlib import Path
import re
import sys
from xml.sax.saxutils import escape


VERSION = "assocmap.preview.export.v1"
LOGO = Path(__file__).resolve().parent.parent / "public/images/brand/assocmap-logo-256.png"
LABEL = "LOCAL PREVIEW - SYNTHETIC DATA"
MAX_INPUT = 2 * 1024 * 1024
MAX_ARTIFACT = 8 * 1024 * 1024


def unique_object(pairs):
    result = {}
    for key, value in pairs:
        if key in result:
            raise ValueError("duplicate_key")
        result[key] = value
    return result


def invalid_constant(_):
    raise ValueError("nonfinite")


def valid_text(value):
    return isinstance(value, str) and len(value) <= 4000 and all(
        ord(char) >= 32 or char in "\n\r\t" for char in value
    )


def valid_cell(value):
    if value is None or valid_text(value):
        return True
    if type(value) not in (int, Decimal):
        return False
    number = Decimal(value)
    if not number.is_finite():
        return False
    return len(number.as_tuple().digits) <= 200 and (number == 0 or -307 <= number.adjusted() <= 307)


def excel_number(value):
    """Return a safe Excel number, or exact text when Excel would lose digits."""
    if value is None:
        return None
    if isinstance(value, str):
        if not re.fullmatch(r"-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?", value):
            return value
        number = Decimal(value)
    elif type(value) in (int, Decimal):
        number = Decimal(value)
    else:
        return value
    # Inspect the coefficient directly: normalize() may round under the active context.
    coefficient = number.as_tuple().digits
    end = len(coefficient)
    while end > 1 and coefficient[end - 1] == 0:
        end -= 1
    digits = end
    return number if digits <= 15 and (number == 0 or -307 <= number.adjusted() <= 307) else str(value)


def validate(payload):
    if not isinstance(payload, dict) or set(payload) - {"summary", "notes"} != {"version", "format", "scope", "sections"}:
        raise ValueError("invalid_contract")
    if payload["version"] != VERSION or payload["format"] not in ("pdf", "xlsx"):
        raise ValueError("invalid_version_or_format")
    if not valid_text(payload["scope"]) or not payload["scope"]:
        raise ValueError("invalid_scope")
    summary = payload.get("summary", [])
    notes = payload.get("notes", [])
    if not isinstance(summary, list) or len(summary) > 30 or not all(
        isinstance(row, list) and len(row) == 2 and valid_text(row[0]) and valid_cell(row[1]) for row in summary
    ):
        raise ValueError("invalid_summary")
    if not isinstance(notes, list) or len(notes) > 20 or not all(valid_text(note) for note in notes):
        raise ValueError("invalid_notes")
    sections = payload["sections"]
    if not isinstance(sections, list) or not 1 <= len(sections) <= 10:
        raise ValueError("invalid_sections")
    count = 0
    for section in sections:
        if not isinstance(section, dict) or set(section) - {"date_columns", "numeric_columns"} != {"title", "columns", "rows"}:
            raise ValueError("invalid_section")
        title, columns, rows = section["title"], section["columns"], section["rows"]
        if not valid_text(title) or not title:
            raise ValueError("invalid_title")
        if not isinstance(columns, list) or not 1 <= len(columns) <= 15 or not all(
            valid_text(column) and column for column in columns
        ):
            raise ValueError("invalid_columns")
        if not isinstance(rows, list):
            raise ValueError("invalid_rows")
        count += len(rows)
        if count > 5000 or not all(
            isinstance(row, list) and len(row) == len(columns) and all(map(valid_cell, row))
            for row in rows
        ):
            raise ValueError("invalid_rows")
        dates = section.get("date_columns", [])
        if not isinstance(dates, list) or any(type(idx) is not int or not 0 <= idx < len(columns) for idx in dates):
            raise ValueError("invalid_date_columns")
        numbers = section.get("numeric_columns", [])
        if not isinstance(numbers, list) or any(type(idx) is not int or not 0 <= idx < len(columns) for idx in numbers) or set(numbers) & set(dates):
            raise ValueError("invalid_numeric_columns")
        for row in rows:
            for idx in dates:
                if row[idx] is not None and (not isinstance(row[idx], str) or date.fromisoformat(row[idx]).isoformat() != row[idx]):
                    raise ValueError("invalid_report_date")
    return payload


def column_weights(section):
    # Cap the influence of outliers so one long note cannot consume the page.
    for index, label in enumerate(section["columns"]):
        sizes = sorted(len(str(row[index])) for row in section["rows"] if row[index] is not None)
        typical = sizes[(len(sizes) - 1) * 3 // 4] if sizes else 0
        yield min(42, max(10, len(label), typical))


def pdf(payload):
    import reportlab
    from reportlab.lib import colors
    from reportlab.lib.enums import TA_RIGHT
    from reportlab.lib.pagesizes import A4, landscape
    from reportlab.lib.styles import ParagraphStyle
    from reportlab.pdfbase import pdfmetrics
    from reportlab.pdfbase.ttfonts import TTFont
    from reportlab.platypus import Image, LongTable, Paragraph, SimpleDocTemplate, Spacer, Table, TableStyle

    fonts = Path(reportlab.__file__).resolve().parent / "fonts"
    system_fonts = Path(os.environ.get("WINDIR", "C:/Windows")) / "Fonts"
    use_arial = (system_fonts / "arial.ttf").is_file() and (system_fonts / "arialbd.ttf").is_file()
    font_files = ((system_fonts / "arial.ttf", system_fonts / "arialbd.ttf") if use_arial
                  else (fonts / "Vera.ttf", fonts / "VeraBd.ttf"))
    for name, file in zip(("Preview", "PreviewBold"), font_files):
        pdfmetrics.registerFont(TTFont(name, str(file)))
    ink = colors.HexColor("#203449")
    blue = colors.HexColor("#2878B5")
    normal = ParagraphStyle("Cell", fontName="Preview", fontSize=10, leading=13, textColor=ink)
    heading = ParagraphStyle("Heading", parent=normal, fontName="PreviewBold", fontSize=16, leading=20)
    numeric = ParagraphStyle("Number", parent=normal, alignment=TA_RIGHT)
    small_heading = ParagraphStyle("Section", parent=heading, fontSize=10, leading=14, keepWithNext=True)
    record_count = ParagraphStyle("RecordCount", parent=normal, keepWithNext=True)
    column_heading = ParagraphStyle("Column", parent=normal, fontName="PreviewBold", textColor=colors.white)

    def paragraph(value, style=normal):
        text = "Unavailable" if value is None else str(value)
        glyphs = pdfmetrics.getFont(style.fontName).face.charToGlyph
        if any(not character.isspace() and ord(character) not in glyphs for character in text):
            raise ValueError("unsupported_pdf_character")
        return Paragraph(escape(text).replace("\n", "<br/>"), style)

    buffer = BytesIO()
    sections = payload["sections"]
    page_size = landscape(A4) if max(len(section["columns"]) for section in sections) > 6 else A4
    doc = SimpleDocTemplate(buffer, pagesize=page_size, rightMargin=28, leftMargin=28,
                            topMargin=30, bottomMargin=35, title=sections[0]["title"],
                            author="ASSOCMAP", subject=LABEL, pageCompression=0)
    # Keep the issuing mark in the upper-left with the report title as the primary text.
    header = Table([[Image(str(LOGO), width=38, height=38), paragraph(sections[0]["title"], heading)]],
                   colWidths=[52, doc.width - 52], hAlign="LEFT")
    header.setStyle(TableStyle([("VALIGN", (0, 0), (-1, -1), "MIDDLE"), ("LEFTPADDING", (0, 0), (0, 0), 0)]))
    scope_lines = payload["scope"].splitlines()
    middle = (len(scope_lines) + 1) // 2
    scope = Table([[paragraph("\n".join(scope_lines[:middle])), paragraph("\n".join(scope_lines[middle:]))]],
                  colWidths=[doc.width * .55, doc.width * .45], hAlign="LEFT")
    scope.setStyle(TableStyle([("VALIGN", (0, 0), (-1, -1), "TOP"), ("LEFTPADDING", (0, 0), (0, 0), 0)]))
    story = [header, paragraph(LABEL, small_heading), scope, Spacer(1, 9),
             paragraph("Report summary", small_heading)]
    for label, value in payload.get("summary", []):
        story.append(paragraph(f"{label}: {'Unavailable' if value is None else value}"))
    for note in payload.get("notes", []):
        story.append(paragraph(note))
    if payload.get("summary") or payload.get("notes"):
        story.append(Spacer(1, 9))
    if sections[0]["columns"] != ["Metric", "Value"]:
        for section in sections:
            story.append(paragraph(f"{section['title']}: {len(section['rows'])} records"))
        story.extend((Spacer(1, 12), paragraph(sections[0]["title"], small_heading)))
    for index, section in enumerate(sections):
        if index:
            story.extend((Spacer(1, 15), paragraph(section["title"], small_heading)))
        story.append(paragraph(f"{len(section['rows'])} records", record_count))
        rows = [[paragraph(value, column_heading) for value in section["columns"]]]
        rows.extend([paragraph(cell, numeric if isinstance(cell, (int, Decimal)) or index in section.get("numeric_columns", []) else normal)
                     for index, cell in enumerate(row)] for row in section["rows"])
        if not section["rows"]:
            story.append(paragraph("No matching records."))
        weights = list(column_weights(section))
        minimums = []
        for index, label in enumerate(section["columns"]):
            widest = max((pdfmetrics.stringWidth(word, "PreviewBold", 10) for word in label.split()), default=0)
            for row in section["rows"]:
                for word in str(row[index] if row[index] is not None else "Unavailable").split():
                    widest = max(widest, pdfmetrics.stringWidth(word, "Preview", 10))
            minimums.append(min(100, widest + 13))
        available = doc.width - 12
        spare = max(0, available - sum(minimums))
        scale = min(1, available / sum(minimums))
        table = LongTable(rows, colWidths=[floor * scale + spare * weight / sum(weights)
                                          for floor, weight in zip(minimums, weights)],
                          repeatRows=1, splitByRow=1, splitInRow=1, hAlign="LEFT")
        table.setStyle(TableStyle([
            ("BACKGROUND", (0, 0), (-1, 0), blue),
            ("ROWBACKGROUNDS", (0, 1), (-1, -1), [colors.white, colors.HexColor("#F3F6F9")]),
            ("VALIGN", (0, 0), (-1, -1), "TOP"),
            ("BOTTOMPADDING", (0, 0), (-1, -1), 5),
            ("LINEBELOW", (0, 1), (-1, -1), .3, colors.HexColor("#DFE7EE")),
        ]))
        story.append(table)

    def footer(canvas, document):
        # Declare the document language for assistive technology.
        canvas.setCatalogEntry("Lang", "en")
        canvas.setFont("Preview", 8)
        canvas.setFillColor(ink)
        canvas.drawString(28, 18, LABEL)
        canvas.drawRightString(page_size[0] - 28, 18, f"Page {document.page}")

    doc.build(story, onFirstPage=footer, onLaterPages=footer)
    return buffer.getvalue()


def xlsx(payload):
    from openpyxl import Workbook
    from openpyxl.drawing.image import Image
    from openpyxl.styles import Alignment, Font, PatternFill
    from openpyxl.utils import get_column_letter

    workbook = Workbook()
    workbook.remove(workbook.active)
    workbook.properties.title = payload["sections"][0]["title"]
    workbook.properties.language = "en"
    workbook.properties.subject = LABEL
    information = workbook.create_sheet("Report information")
    logo = Image(str(LOGO))
    logo.width = logo.height = 40
    information.add_image(logo, "A1")
    information["B1"] = workbook.properties.title
    information["B1"].data_type = "s"
    information["B1"].font = Font(bold=True, size=14, color="203449")
    information.row_dimensions[1].height = 35
    information.column_dimensions["A"].width = 27
    information.column_dimensions["B"].width = 65
    information.append(["Data source", LABEL])
    information.append(["Number precision", "Values exceeding 15 significant digits are stored as text to preserve their exact digits."])
    information.cell(information.max_row, 2).data_type = "s"
    for line in payload["scope"].splitlines():
        label, separator, value = line.partition(":")
        information.append([label, value.strip()] if separator else ["Scope", line])
        for cell in information[information.max_row]:
            cell.data_type = "s"
    if payload.get("summary"):
        information.append(["Report summary", "Value"])
        for label, value in payload["summary"]:
            value = excel_number(value)
            information.append([label, value])
            information.cell(information.max_row, 1).data_type = "s"
            if isinstance(value, str):
                information.cell(information.max_row, 2).data_type = "s"
    for note in payload.get("notes", []):
        information.append(["Calculation note", note])
        information.cell(information.max_row, 2).data_type = "s"
        information.row_dimensions[information.max_row].height = min(409, max(20, math.ceil(len(note) / 60) * 16))
    information.append(["Report section", "Records"])
    for cell in information[information.max_row]:
        cell.font = Font(bold=True, color="FFFFFF")
        cell.fill = PatternFill("solid", fgColor="2878B5")
    for row in information.iter_rows(min_row=2):
        for cell in row:
            cell.alignment = Alignment(vertical="top", wrap_text=True)
    for section in payload["sections"]:
        name = re.sub(r"[\\/*?:\[\]]", " ", section["title"]).strip(" '") or "Report"
        name = name[:31].rstrip(" '")
        candidate = name
        index = 2
        existing = {title.casefold() for title in workbook.sheetnames}
        while candidate.casefold() in existing:
            suffix = f" {index}"
            candidate = name[:31 - len(suffix)] + suffix
            index += 1
        sheet = workbook.create_sheet(candidate)
        information.append([candidate, len(section["rows"])])
        information.cell(information.max_row, 1).data_type = "s"
        rows = [section["columns"], *section["rows"]]
        if not section["rows"]:
            rows.append(["No matching records."])
        for row_index, row in enumerate(rows):
            if row_index and section["rows"]:
                row = [excel_number(value) if index in section.get("numeric_columns", []) or type(value) in (int, Decimal) else value
                       for index, value in enumerate(row)]
            sheet.append(row)
            # Spreadsheet formula-looking source strings are always literal text.
            for cell in sheet[sheet.max_row]:
                if isinstance(cell.value, str):
                    cell.data_type = "s"
                    if sheet.max_row > 1 and section["rows"] and cell.column - 1 in section.get("date_columns", []):
                        cell.value = date.fromisoformat(cell.value)
                        cell.number_format = "yyyy-mm-dd"
                cell.alignment = Alignment(vertical="top", wrap_text=True)
        for cell in sheet[1]:
            cell.font = Font(bold=True, color="FFFFFF")
            cell.fill = PatternFill("solid", fgColor="2878B5")
        last_column = len(section["columns"])
        sheet.freeze_panes = "A2"
        if section["rows"]:
            sheet.auto_filter.ref = f"A1:{get_column_letter(last_column)}{1 + len(section['rows'])}"
        widths = list(column_weights(section))
        for index, width in enumerate(widths, 1):
            sheet.column_dimensions[get_column_letter(index)].width = width + 3
        for index, row in enumerate(rows, 1):
            lines = max(sum(max(1, math.ceil(len(line) / width)) for line in (str(value).splitlines() or [""]))
                        for value, width in zip(row, widths))
            sheet.row_dimensions[index].height = min(409, 15 * lines + 3)
    buffer = BytesIO()
    workbook.save(buffer)
    return buffer.getvalue()


def main():
    try:
        raw = sys.stdin.buffer.read(MAX_INPUT + 1)
        if len(raw) > MAX_INPUT:
            raise ValueError("input_limit")
        payload = validate(json.loads(raw.decode("utf-8"), parse_float=Decimal,
                                      object_pairs_hook=unique_object, parse_constant=invalid_constant))
        artifact = (pdf if payload["format"] == "pdf" else xlsx)(payload)
        if not 0 < len(artifact) <= MAX_ARTIFACT:
            raise ValueError("artifact_limit")
        sys.stdout.buffer.write(artifact)
        return 0
    except Exception:
        # Never emit a partial artifact or any private source values.
        sys.stderr.write("Local report rendering failed.\n")
        return 1


if __name__ == "__main__":
    raise SystemExit(main())
