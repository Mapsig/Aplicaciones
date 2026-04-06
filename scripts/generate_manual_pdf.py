#!/usr/bin/env python3
from __future__ import annotations

import argparse
import html
import re
import subprocess
from datetime import datetime
from pathlib import Path
from typing import Iterable, List

from reportlab.lib import colors
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle, getSampleStyleSheet
from reportlab.lib.units import mm
from reportlab.platypus import (
    HRFlowable,
    Image,
    ListFlowable,
    ListItem,
    PageBreak,
    Paragraph,
    SimpleDocTemplate,
    Spacer,
    Table,
    TableStyle,
)


def ensure_logo_png(svg_path: Path, target_png: Path) -> Path:
    target_png.parent.mkdir(parents=True, exist_ok=True)
    subprocess.run(
        [
            "sips",
            "-s",
            "format",
            "png",
            str(svg_path),
            "--out",
            str(target_png),
        ],
        check=True,
        stdout=subprocess.DEVNULL,
        stderr=subprocess.DEVNULL,
    )
    return target_png


def styles():
    base = getSampleStyleSheet()
    return {
        "title": ParagraphStyle(
            "TitlePB",
            parent=base["Title"],
            fontName="Helvetica-Bold",
            fontSize=28,
            leading=32,
            textColor=colors.HexColor("#0c408a"),
            spaceAfter=8,
        ),
        "subtitle": ParagraphStyle(
            "SubtitlePB",
            parent=base["Normal"],
            fontName="Helvetica",
            fontSize=11,
            leading=15,
            textColor=colors.HexColor("#375273"),
            spaceAfter=6,
        ),
        "h1": ParagraphStyle(
            "H1PB",
            parent=base["Heading1"],
            fontName="Helvetica-Bold",
            fontSize=18,
            leading=22,
            textColor=colors.HexColor("#0c408a"),
            spaceBefore=12,
            spaceAfter=6,
        ),
        "h2": ParagraphStyle(
            "H2PB",
            parent=base["Heading2"],
            fontName="Helvetica-Bold",
            fontSize=14,
            leading=18,
            textColor=colors.HexColor("#03295f"),
            spaceBefore=10,
            spaceAfter=4,
        ),
        "h3": ParagraphStyle(
            "H3PB",
            parent=base["Heading3"],
            fontName="Helvetica-Bold",
            fontSize=11,
            leading=14,
            textColor=colors.HexColor("#0f2947"),
            spaceBefore=8,
            spaceAfter=2,
        ),
        "body": ParagraphStyle(
            "BodyPB",
            parent=base["Normal"],
            fontName="Helvetica",
            fontSize=10,
            leading=14,
            textColor=colors.HexColor("#0f2947"),
            spaceAfter=4,
        ),
        "code": ParagraphStyle(
            "CodePB",
            parent=base["Code"],
            fontName="Courier",
            fontSize=8.6,
            leading=11,
            backColor=colors.HexColor("#f3f8ff"),
            borderColor=colors.HexColor("#cdd9e6"),
            borderWidth=0.6,
            borderPadding=6,
            borderRadius=3,
            spaceBefore=4,
            spaceAfter=6,
        ),
        "footer": ParagraphStyle(
            "FooterPB",
            parent=base["Normal"],
            fontName="Helvetica",
            fontSize=8,
            leading=10,
            textColor=colors.HexColor("#5a6c82"),
        ),
    }


def paragraph(text: str, style: ParagraphStyle) -> Paragraph:
    escaped = html.escape(text).replace("\n", "<br/>")
    return Paragraph(escaped, style)


def bullets(lines: Iterable[str], body_style: ParagraphStyle) -> ListFlowable:
    items = [
        ListItem(paragraph(line.strip()[2:].strip(), body_style), leftIndent=8)
        for line in lines
        if line.strip().startswith("- ")
    ]
    return ListFlowable(items, bulletType="bullet", start="circle", leftIndent=14)


def numbers(lines: Iterable[str], body_style: ParagraphStyle) -> ListFlowable:
    items = []
    for line in lines:
        m = re.match(r"^\s*\d+\.\s+(.*)$", line)
        if m:
            items.append(ListItem(paragraph(m.group(1).strip(), body_style), leftIndent=8))
    return ListFlowable(items, bulletType="1", leftIndent=14)


def parse_markdown(md_text: str, s: dict) -> List:
    story: List = []
    lines = md_text.splitlines()
    i = 0
    in_code = False
    code_lines: List[str] = []

    while i < len(lines):
        line = lines[i]
        stripped = line.strip()

        if stripped.startswith("```"):
            if not in_code:
                in_code = True
                code_lines = []
            else:
                in_code = False
                story.append(paragraph("\n".join(code_lines), s["code"]))
                code_lines = []
            i += 1
            continue

        if in_code:
            code_lines.append(line)
            i += 1
            continue

        if stripped == "":
            story.append(Spacer(1, 2.5))
            i += 1
            continue

        if stripped == "---":
            story.append(Spacer(1, 4))
            story.append(HRFlowable(width="100%", thickness=0.6, color=colors.HexColor("#cdd9e6")))
            story.append(Spacer(1, 4))
            i += 1
            continue

        if stripped.startswith("# "):
            story.append(paragraph(stripped[2:].strip(), s["h1"]))
            i += 1
            continue
        if stripped.startswith("## "):
            story.append(paragraph(stripped[3:].strip(), s["h2"]))
            i += 1
            continue
        if stripped.startswith("### "):
            story.append(paragraph(stripped[4:].strip(), s["h3"]))
            i += 1
            continue

        if stripped.startswith("- "):
            block = []
            while i < len(lines) and lines[i].strip().startswith("- "):
                block.append(lines[i])
                i += 1
            story.append(bullets(block, s["body"]))
            story.append(Spacer(1, 2))
            continue

        if re.match(r"^\s*\d+\.\s+", stripped):
            block = []
            while i < len(lines) and re.match(r"^\s*\d+\.\s+", lines[i].strip()):
                block.append(lines[i])
                i += 1
            story.append(numbers(block, s["body"]))
            story.append(Spacer(1, 2))
            continue

        story.append(paragraph(stripped, s["body"]))
        i += 1

    return story


def build_cover(story: List, s: dict, logo_png: Path):
    story.append(Spacer(1, 12 * mm))
    if logo_png.is_file():
        img = Image(str(logo_png))
        img.drawWidth = 82 * mm
        img.drawHeight = 22 * mm
        img.hAlign = "LEFT"
        story.append(img)
    story.append(Spacer(1, 8 * mm))
    story.append(paragraph("Manual de Implementacion y Migracion", s["title"]))
    story.append(paragraph("Plataforma mapsig.cl (PHP + MySQL)", s["title"]))
    story.append(Spacer(1, 6 * mm))
    story.append(
        paragraph(
            "Documento tecnico-operativo consolidado con foco en conexion a BD, migracion de datos y soporte de produccion.",
            s["subtitle"],
        )
    )

    meta = Table(
        [
            ["Proyecto", "Aplicaciones Mapsig"],
            ["Ambiente", "Produccion - mapsig.cl/aplicaciones"],
            ["Fecha", datetime.now().strftime("%d-%m-%Y %H:%M")],
            ["Version", "v1.0 (consolidado)"],
        ],
        colWidths=[36 * mm, 120 * mm],
        hAlign="LEFT",
    )
    meta.setStyle(
        TableStyle(
            [
                ("BACKGROUND", (0, 0), (0, -1), colors.HexColor("#e6f1ff")),
                ("TEXTCOLOR", (0, 0), (-1, -1), colors.HexColor("#0f2947")),
                ("FONTNAME", (0, 0), (0, -1), "Helvetica-Bold"),
                ("FONTNAME", (1, 0), (1, -1), "Helvetica"),
                ("FONTSIZE", (0, 0), (-1, -1), 9),
                ("GRID", (0, 0), (-1, -1), 0.5, colors.HexColor("#cdd9e6")),
                ("LEFTPADDING", (0, 0), (-1, -1), 6),
                ("RIGHTPADDING", (0, 0), (-1, -1), 6),
                ("TOPPADDING", (0, 0), (-1, -1), 5),
                ("BOTTOMPADDING", (0, 0), (-1, -1), 5),
            ]
        )
    )
    story.append(Spacer(1, 5 * mm))
    story.append(meta)
    story.append(Spacer(1, 8 * mm))
    story.append(paragraph("Confidencial - Uso interno Group PB Telecom SpA", s["subtitle"]))
    story.append(PageBreak())


def build_printable_checklist(story: List, s: dict):
    items = [
        "BD y usuario MySQL creados y con privilegios ALL.",
        ".env cargado con credenciales correctas.",
        "Conexion PDO valida desde PHP.",
        "install.php ejecutado y admin creado.",
        "migrate.php ejecutado (columnas/tablas/indices).",
        "Control Gastos con datos visibles.",
        "Empalmes con datos visibles.",
        "Zener con datos visibles.",
        "APIs /health respondiendo OK.",
        "Modulo Admin visible solo para admin.",
        "Backup SQL completo generado.",
        "install.php y migrate.php protegidos o eliminados.",
    ]

    story.append(PageBreak())
    story.append(paragraph("Checklist Imprimible de Cierre", s["h1"]))
    rows = [["OK", "Verificacion"]] + [["[  ]", item] for item in items]
    table = Table(rows, colWidths=[16 * mm, 156 * mm], hAlign="LEFT")
    table.setStyle(
        TableStyle(
            [
                ("BACKGROUND", (0, 0), (-1, 0), colors.HexColor("#e6f1ff")),
                ("FONTNAME", (0, 0), (-1, 0), "Helvetica-Bold"),
                ("FONTNAME", (0, 1), (-1, -1), "Helvetica"),
                ("FONTSIZE", (0, 0), (-1, -1), 10),
                ("GRID", (0, 0), (-1, -1), 0.5, colors.HexColor("#cdd9e6")),
                ("LEFTPADDING", (0, 0), (-1, -1), 6),
                ("RIGHTPADDING", (0, 0), (-1, -1), 6),
                ("TOPPADDING", (0, 0), (-1, -1), 7),
                ("BOTTOMPADDING", (0, 0), (-1, -1), 7),
                ("VALIGN", (0, 0), (-1, -1), "MIDDLE"),
            ]
        )
    )
    story.append(Spacer(1, 3 * mm))
    story.append(table)


def footer(canvas, doc):
    canvas.saveState()
    canvas.setFont("Helvetica", 8)
    canvas.setFillColor(colors.HexColor("#5a6c82"))
    canvas.drawString(doc.leftMargin, 10 * mm, "mapsig.cl/aplicaciones - Manual PHP + MySQL")
    canvas.drawRightString(A4[0] - doc.rightMargin, 10 * mm, f"Pagina {doc.page}")
    canvas.restoreState()


def main():
    parser = argparse.ArgumentParser(description="Genera PDF corporativo desde manual markdown")
    parser.add_argument("--input", default="MANUAL_PHPMYSQL_MAPSIG.md")
    parser.add_argument("--output", default="MANUAL_PHPMYSQL_MAPSIG.pdf")
    parser.add_argument("--logo", default="public/control-gastos/assets/group-pb-logo.svg")
    args = parser.parse_args()

    input_path = Path(args.input)
    output_path = Path(args.output)
    logo_svg = Path(args.logo)
    logo_png = Path("exports") / "group-pb-logo.print.png"

    md_text = input_path.read_text(encoding="utf-8")
    ensure_logo_png(logo_svg, logo_png)

    s = styles()
    story: List = []
    build_cover(story, s, logo_png)
    story.extend(parse_markdown(md_text, s))
    build_printable_checklist(story, s)

    doc = SimpleDocTemplate(
        str(output_path),
        pagesize=A4,
        leftMargin=18 * mm,
        rightMargin=18 * mm,
        topMargin=16 * mm,
        bottomMargin=16 * mm,
        title="Manual PHP + MySQL Mapsig",
        author="Group PB Telecom SpA",
        subject="Manual operativo",
    )
    doc.build(story, onFirstPage=footer, onLaterPages=footer)


if __name__ == "__main__":
    main()
