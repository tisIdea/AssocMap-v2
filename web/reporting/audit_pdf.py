"""Render an authorized audit export using the existing reporting runtime."""

import json
import os
from io import BytesIO
from pathlib import Path
import sys
from xml.sax.saxutils import escape

import reportlab
from reportlab.lib import colors
from reportlab.lib.pagesizes import A4, LETTER, landscape
from reportlab.lib.enums import TA_RIGHT
from reportlab.lib.styles import ParagraphStyle
from reportlab.pdfbase import pdfmetrics
from reportlab.pdfbase.ttfonts import TTFont
from reportlab.platypus import Image, LongTable, Paragraph, SimpleDocTemplate, Spacer, Table, TableStyle


def render(payload):
    settings = payload["settings"]
    page = {"a4": A4, "letter": LETTER}[settings["paper"]]
    if settings["orientation"] == "landscape":
        page = landscape(page)
    margin = {"standard": 34, "narrow": 20}[settings["margin"]]
    fonts = Path(reportlab.__file__).parent / "fonts"
    windows = Path(os.environ.get("WINDIR", "C:/Windows")) / "Fonts"
    linux = Path("/usr/share/fonts/truetype/dejavu")
    pairs = [
        (windows / "arial.ttf", windows / "arialbd.ttf"),
        (linux / "DejaVuSans.ttf", linux / "DejaVuSans-Bold.ttf"),
        (fonts / "Vera.ttf", fonts / "VeraBd.ttf"),
    ]
    # Embed available local fonts so names and supported currency glyphs remain selectable.
    for regular, heavy in pairs:
        if not regular.is_file() or not heavy.is_file():
            continue
        try:
            body = TTFont("AuditBody", str(regular))
            heading = TTFont("AuditBold", str(heavy))
        except (OSError, MemoryError):
            # Some Windows system font files are visible but cannot be read by a subprocess.
            continue
        pdfmetrics.registerFont(body)
        pdfmetrics.registerFont(heading)
        break
    else:
        raise RuntimeError("No embeddable audit report font is available.")
    normal = ParagraphStyle("Audit Text", fontName="AuditBody", fontSize=9, leading=12)
    bold = ParagraphStyle("Audit Label", parent=normal, fontName="AuditBold")
    title = ParagraphStyle("Audit Title", parent=bold, fontSize=23, leading=28)

    meta = ParagraphStyle("Audit Context", parent=normal, fontSize=8.5, leading=11)
    metric = ParagraphStyle("Audit Metric", parent=bold, fontSize=13, leading=17, alignment=TA_RIGHT)
    metric_label = ParagraphStyle("Audit Metric Label", parent=meta, alignment=TA_RIGHT)

    def paragraph(value, style=normal):
        # ReportLab paragraphs interpret markup, so every value must stay literal.
        return Paragraph(escape(str(value)).replace("\n", "<br/>"), style)

    output = BytesIO()
    document = SimpleDocTemplate(output, pagesize=page, leftMargin=margin, rightMargin=margin,
                                 topMargin=margin, bottomMargin=margin + 10,
                                 title="Audit Log Report", author="AssocMap", lang="en-PH")
    # Mirror the preview hierarchy with a short title block, context grid and outcome summary.
    usable_width = document.width - 12
    context = payload["context"]
    logo = Path(__file__).resolve().parent.parent / "public/images/brand/assocmap-logo-128.png"
    brand = Table([[Image(str(logo), width=15, height=15), paragraph("AssocMap", bold)]],
                  colWidths=[19, usable_width - 19], hAlign="LEFT")
    brand.setStyle(TableStyle([
        ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
        ("LEFTPADDING", (0, 0), (-1, -1), 0),
        ("TOPPADDING", (0, 0), (-1, -1), 0),
        ("BOTTOMPADDING", (0, 0), (-1, -1), 2),
    ]))
    story = [brand, paragraph("Audit Log Report", title),
             paragraph(f"{context['Period']} (PHT)", meta), Spacer(1, 7)]
    fields = [[paragraph(label, bold), paragraph(value, meta)]
              for label, value in context.items() if label != "Period"]
    grid = [fields[index:index + 4] for index in range(0, len(fields), 4)]
    context_table = Table(grid, colWidths=[usable_width / 4] * 4, hAlign="LEFT")
    context_table.setStyle(TableStyle([
        ("LINEABOVE", (0, 0), (-1, 0), 1, colors.HexColor("#303840")),
        ("VALIGN", (0, 0), (-1, -1), "TOP"),
        ("TOPPADDING", (0, 0), (-1, -1), 5),
        ("BOTTOMPADDING", (0, 0), (-1, -1), 4),
    ]))
    story.extend([context_table, Spacer(1, 4),
                  paragraph("Earlier project and account history is not included.", meta),
                  paragraph("Not recorded indicates unavailable information.", meta), Spacer(1, 6)])
    counts = payload["counts"]
    summary = Table([[paragraph("Summary", bold), "", "", ""],
                     [paragraph(label, metric_label) for label in counts],
                     [paragraph(f"{count:,}", metric) for count in counts.values()]],
                    colWidths=[usable_width / 4] * 4, hAlign="LEFT")
    summary.setStyle(TableStyle([
        ("SPAN", (0, 0), (-1, 0)),
        ("LINEABOVE", (0, 0), (-1, 0), .6, colors.grey),
        ("LINEBELOW", (0, -1), (-1, -1), .6, colors.grey),
        ("BOTTOMPADDING", (0, 1), (-1, 1), 0),
    ]))
    summary.keepWithNext = True
    story.extend([summary, Spacer(1, 8)])
    if payload["rows"]:
        headings = ["Date and time (PHT)", "User", "Role", "Action", "Affected record", "Outcome"]
        rows = [[paragraph(label, bold) for label in headings]]
        rows.extend([paragraph(value) for value in row] for row in payload["rows"])
        table = LongTable(rows, colWidths=[usable_width * fraction
                          for fraction in (.17, .16, .15, .16, .25, .11)], repeatRows=1,
                          splitByRow=1, hAlign="LEFT")
        table.setStyle(TableStyle([
            ("VALIGN", (0, 0), (-1, -1), "TOP"),
            ("BACKGROUND", (0, 0), (-1, 0), colors.HexColor("#eeeeee")),
            ("GRID", (0, 0), (-1, -1), .35, colors.grey),
        ]))
        story.append(table)
    else:
        story.append(paragraph("No audit entries match this report."))

    def footer(canvas, doc):
        if settings["page_numbers"]:
            canvas.setFont("AuditBody", 8)
            canvas.drawRightString(page[0] - margin, 15, f"Page {doc.page}")

    document.build(story, onFirstPage=footer, onLaterPages=footer)
    return output.getvalue()


if __name__ == "__main__":
    sys.stdout.buffer.write(render(json.load(sys.stdin.buffer)))
