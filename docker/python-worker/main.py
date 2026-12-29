import io
import json
import os
import tempfile
from typing import Optional

import fitz
from fastapi import FastAPI, File, Form, HTTPException, UploadFile
from fastapi.responses import JSONResponse, Response
from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
from pyhanko.sign import fields, signers, timestamps
from pyhanko.sign.fields import SigFieldSpec

app = FastAPI(title="Firmador Python PDF Worker", version="1.0.0")


@app.get("/health")
def health() -> dict[str, str]:
    return {"status": "ok"}


@app.post("/sign/pades")
async def sign_pades(
    pdf: UploadFile = File(...),
    certificate: UploadFile = File(...),
    passphrase: str = Form(""),
    reason: str = Form("Firma electrónica"),
    location: str = Form(""),
    field_name: str = Form("Signature1"),
    tsa_url: Optional[str] = Form(None),
    page: int = Form(0),
    visible: bool = Form(False),
    x1: float = Form(36),
    y1: float = Form(36),
    x2: float = Form(240),
    y2: float = Form(96),
) -> Response:
    pdf_bytes = await pdf.read()
    cert_bytes = await certificate.read()

    if not pdf_bytes or not cert_bytes:
        raise HTTPException(status_code=400, detail="PDF and certificate files are required.")

    with tempfile.NamedTemporaryFile(suffix=".p12", delete=False) as cert_tmp:
        cert_tmp.write(cert_bytes)
        cert_path = cert_tmp.name

    try:
        pass_bytes = passphrase.encode("utf-8") if passphrase else None
        signer = signers.SimpleSigner.load_pkcs12(
            pfx_file=cert_path,
            passphrase=pass_bytes,
        )
        if signer is None:
            raise HTTPException(status_code=400, detail="Could not load PKCS#12 certificate.")

        timestamper = timestamps.HTTPTimeStamper(tsa_url) if tsa_url else None

        pdf_stream = io.BytesIO(pdf_bytes)
        writer = IncrementalPdfFileWriter(pdf_stream)

        box = (x1, y1, x2, y2) if visible else None
        fields.append_signature_field(
            writer,
            sig_field_spec=SigFieldSpec(
                sig_field_name=field_name,
                on_page=page,
                box=box,
            ),
        )

        meta = signers.PdfSignatureMetadata(
            field_name=field_name,
            reason=reason or None,
            location=location or None,
            md_algorithm="sha256",
        )

        out = io.BytesIO()
        pdf_signer = signers.PdfSigner(
            meta,
            signer=signer,
            timestamper=timestamper,
        )
        pdf_signer.sign_pdf(writer, output=out)

        return Response(
            content=out.getvalue(),
            media_type="application/pdf",
            headers={"Content-Disposition": 'attachment; filename="signed.pdf"'},
        )
    except HTTPException:
        raise
    except Exception as exc:
        raise HTTPException(status_code=422, detail=f"PAdES signing failed: {exc}") from exc
    finally:
        if os.path.exists(cert_path):
            os.remove(cert_path)


@app.post("/redact")
async def redact_pdf(
    pdf: UploadFile = File(...),
    redactions: str = Form("[]"),
) -> Response:
    """
    Applies permanent redactions using normalized (0..1) coordinates:
    [{"page": 1, "x": 0.1, "y": 0.2, "width": 0.3, "height": 0.05}]
    """
    pdf_bytes = await pdf.read()
    try:
        items = json.loads(redactions)
    except json.JSONDecodeError as exc:
        raise HTTPException(status_code=400, detail=f"Invalid redactions JSON: {exc}") from exc

    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        by_page: dict[int, list[dict]] = {}
        for item in items:
            page_num = int(item.get("page", 1))
            by_page.setdefault(page_num, []).append(item)

        for page_num, rects in by_page.items():
            if page_num < 1 or page_num > len(doc):
                continue
            page = doc[page_num - 1]
            pw, ph = page.rect.width, page.rect.height
            for r in rects:
                x0 = float(r["x"]) * pw
                y0 = float(r["y"]) * ph
                x1 = x0 + float(r["width"]) * pw
                y1 = y0 + float(r["height"]) * ph
                page.add_redact_annot(fitz.Rect(x0, y0, x1, y1), fill=(0, 0, 0))
            page.apply_redactions()

        out = doc.tobytes(garbage=4, deflate=True)
        return Response(
            content=out,
            media_type="application/pdf",
            headers={"Content-Disposition": 'attachment; filename="censurado.pdf"'},
        )
    finally:
        doc.close()


@app.post("/forms/inspect")
async def inspect_forms(pdf: UploadFile = File(...)) -> JSONResponse:
    pdf_bytes = await pdf.read()
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        result = []
        for idx, page in enumerate(doc, start=1):
            for widget in page.widgets() or []:
                result.append({
                    "page": idx,
                    "name": widget.field_name,
                    "type": widget.field_type_string,
                    "value": widget.field_value,
                })
        return JSONResponse({"fields": result})
    finally:
        doc.close()


@app.post("/forms/fill")
async def fill_forms(
    pdf: UploadFile = File(...),
    values: str = Form("{}"),
    new_fields: str = Form("[]"),
) -> Response:
    pdf_bytes = await pdf.read()
    try:
        field_values = json.loads(values)
        created_fields = json.loads(new_fields)
    except json.JSONDecodeError as exc:
        raise HTTPException(status_code=400, detail=f"Invalid JSON payload: {exc}") from exc

    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        for page in doc:
            for widget in page.widgets() or []:
                if widget.field_name in field_values:
                    val = field_values[widget.field_name]
                    widget.field_value = bool(val) if widget.field_type == fitz.PDF_WIDGET_TYPE_CHECKBOX else str(val)
                    widget.update()

        for item in created_fields:
            page_num = int(item.get("page", 1))
            if page_num < 1 or page_num > len(doc):
                continue
            page = doc[page_num - 1]
            pw, ph = page.rect.width, page.rect.height
            x0 = float(item.get("x", 0.1)) * pw
            y0 = float(item.get("y", 0.1)) * ph
            x1 = x0 + float(item.get("width", 0.25)) * pw
            y1 = y0 + float(item.get("height", 0.04)) * ph

            widget = fitz.Widget()
            widget.field_name = str(item.get("name", f"campo_{page_num}"))
            widget.rect = fitz.Rect(x0, y0, x1, y1)
            kind = str(item.get("type", "text")).lower()
            if kind == "checkbox":
                widget.field_type = fitz.PDF_WIDGET_TYPE_CHECKBOX
                widget.field_value = bool(item.get("value", False))
            else:
                widget.field_type = fitz.PDF_WIDGET_TYPE_TEXT
                widget.field_value = str(item.get("value", ""))
            page.add_widget(widget)

        out = doc.tobytes(deflate=True)
        return Response(
            content=out,
            media_type="application/pdf",
            headers={"Content-Disposition": 'attachment; filename="formulario.pdf"'},
        )
    finally:
        doc.close()


@app.post("/crop")
async def crop_pdf(
    pdf: UploadFile = File(...),
    x: float = Form(0.0),
    y: float = Form(0.0),
    width: float = Form(1.0),
    height: float = Form(1.0),
    page: int = Form(0),
) -> Response:
    pdf_bytes = await pdf.read()
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        target_pages = [page - 1] if 1 <= page <= len(doc) else range(len(doc))
        for idx in target_pages:
            p = doc[idx]
            pw, ph = p.rect.width, p.rect.height
            x0 = max(0.0, min(1.0, x)) * pw
            y0 = max(0.0, min(1.0, y)) * ph
            x1 = max(x0 + 1.0, min(1.0, x + width) * pw)
            y1 = max(y0 + 1.0, min(1.0, y + height) * ph)
            p.set_cropbox(fitz.Rect(x0, y0, x1, y1))

        out = doc.tobytes(deflate=True)
        return Response(
            content=out,
            media_type="application/pdf",
            headers={"Content-Disposition": 'attachment; filename="recortado.pdf"'},
        )
    finally:
        doc.close()


@app.post("/convert/pdf-to-office")
async def convert_pdf_to_office(
    pdf: UploadFile = File(...),
    target: str = Form("docx"),
) -> Response:
    pdf_bytes = await pdf.read()
    fmt = target.lower().strip()
    if fmt not in {"docx", "xlsx", "pptx"}:
        raise HTTPException(status_code=400, detail="Target format must be docx, xlsx, or pptx.")

    with tempfile.NamedTemporaryFile(suffix=".pdf", delete=False) as in_tmp:
        in_tmp.write(pdf_bytes)
        in_path = in_tmp.name

    out_path = f"{in_path}.{fmt}"
    try:
        if fmt == "docx":
            from pdf2docx import Converter

            cv = Converter(in_path)
            cv.convert(out_path)
            cv.close()
            mime = "application/vnd.openxmlformats-officedocument.wordprocessingml.document"
        elif fmt == "xlsx":
            import openpyxl

            wb = openpyxl.Workbook()
            ws = wb.active
            ws.title = "PDF"
            doc = fitz.open(in_path)
            for page_idx, p in enumerate(doc, start=1):
                ws.append([f"--- Página {page_idx} ---"])
                for line in p.get_text("text").splitlines():
                    if line.strip():
                        ws.append([line])
            doc.close()
            wb.save(out_path)
            mime = "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"
        else:
            from pptx import Presentation
            from pptx.util import Inches

            prs = Presentation()
            blank_layout = prs.slide_layouts[6]
            doc = fitz.open(in_path)
            for p in doc:
                pix = p.get_pixmap(dpi=150)
                img_tmp = f"{in_path}_{p.number}.png"
                pix.save(img_tmp)
                slide = prs.slides.add_slide(blank_layout)
                slide.shapes.add_picture(img_tmp, Inches(0.25), Inches(0.25), width=Inches(9.5))
                os.remove(img_tmp)
            doc.close()
            prs.save(out_path)
            mime = "application/vnd.openxmlformats-officedocument.presentationml.presentation"

        with open(out_path, "rb") as out_f:
            content = out_f.read()

        return Response(
            content=content,
            media_type=mime,
            headers={"Content-Disposition": f'attachment; filename="convertido.{fmt}"'},
        )
    finally:
        for p in (in_path, out_path):
            if os.path.exists(p):
                os.remove(p)
