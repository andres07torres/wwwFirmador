import asyncio
import io
import ipaddress
import json
import logging
import os
import socket
import tempfile
import uuid
import zipfile
from datetime import datetime
from typing import Optional
from urllib.parse import urlparse

import fitz
import qrcode
from fastapi import FastAPI, File, Form, HTTPException, UploadFile
from fastapi.responses import JSONResponse, Response
from PIL import Image, ImageDraw, ImageFont
from pyhanko import stamp
from pyhanko.pdf_utils import images
from pyhanko.pdf_utils.incremental_writer import IncrementalPdfFileWriter
from pyhanko.sign import fields, signers, timestamps
from pyhanko.sign.fields import SigFieldSpec

app = FastAPI(title="Firmador Python PDF Worker", version="1.0.0")
logger = logging.getLogger("firmador.worker")

MAX_UPLOAD_BYTES = 50 * 1024 * 1024
MAX_CERT_BYTES = 5 * 1024 * 1024


async def _read_limited(upload: UploadFile, max_bytes: int = MAX_UPLOAD_BYTES) -> bytes:
    data = await upload.read()
    if len(data) > max_bytes:
        raise HTTPException(status_code=413, detail="Uploaded file exceeds the maximum allowed size.")
    return data


def _validate_tsa_url(tsa_url: str) -> None:
    parsed = urlparse(tsa_url)
    host = (parsed.hostname or "").lower()
    if parsed.scheme not in ("http", "https") or not host:
        raise HTTPException(status_code=400, detail="Invalid TSA URL.")
    if host in ("localhost", "localhost.localdomain"):
        raise HTTPException(status_code=400, detail="TSA URL cannot target localhost.")
    try:
        infos = socket.getaddrinfo(host, None)
    except socket.gaierror as exc:
        raise HTTPException(status_code=400, detail="Could not resolve TSA host.") from exc
    for info in infos:
        ip = ipaddress.ip_address(info[4][0])
        if ip.is_private or ip.is_loopback or ip.is_link_local or ip.is_reserved or ip.is_multicast:
            raise HTTPException(status_code=400, detail="TSA URL cannot target internal network addresses.")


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
    nx: Optional[float] = Form(None),
    ny: Optional[float] = Form(None),
    nw: Optional[float] = Form(None),
    nh: Optional[float] = Form(None),
    x1: float = Form(36),
    y1: float = Form(36),
    x2: float = Form(240),
    y2: float = Form(96),
) -> Response:
    pdf_bytes = await _read_limited(pdf)
    cert_bytes = await _read_limited(certificate, MAX_CERT_BYTES)

    if not pdf_bytes or not cert_bytes:
        raise HTTPException(status_code=400, detail="PDF and certificate files are required.")

    if tsa_url and tsa_url.strip():
        _validate_tsa_url(tsa_url.strip())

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
        unique_field = f"{field_name}_{uuid.uuid4().hex[:6]}"

        subject = signer.signing_cert.subject.native
        signer_name = str(subject.get("common_name") or subject.get("organization_name") or "Firmante")
        signed_at = datetime.now().strftime("%Y-%m-%d %H:%M:%S")
        place_text = location.strip() if location and location.strip() else "No especificado"

        def build_stamp_image() -> Image.Image:
            w, h = 580, 195
            img = Image.new("RGB", (w, h), "white")
            draw = ImageDraw.Draw(img)

            qr_payload = (
                f"Firmado electronicamente por: {signer_name}\n"
                f"Fecha: {signed_at}\n"
                f"Lugar: {place_text}\n"
                f"Motivo: {reason or 'Firma electronica'}"
            )
            qr = qrcode.QRCode(box_size=4, border=1)
            qr.add_data(qr_payload)
            qr.make(fit=True)
            qr_img = qr.make_image(fill_color="black", back_color="white").convert("RGB")
            qr_size = 165
            qr_img = qr_img.resize((qr_size, qr_size))
            img.paste(qr_img, (15, (h - qr_size) // 2))

            try:
                font_small = ImageFont.truetype("cour.ttf", 16)
                font_name = ImageFont.truetype("courbd.ttf", 26)
                font_meta = ImageFont.truetype("cour.ttf", 13)
            except Exception:
                try:
                    font_small = ImageFont.truetype("arial.ttf", 16)
                    font_name = ImageFont.truetype("arialbd.ttf", 24)
                    font_meta = ImageFont.truetype("arial.ttf", 13)
                except Exception:
                    font_small = ImageFont.load_default()
                    font_name = ImageFont.load_default()
                    font_meta = ImageFont.load_default()

            text_x = 196
            draw.text((text_x, 18), "Firmado electrónicamente por:", fill="#1e293b", font=font_small)

            words = signer_name.upper().split()
            line1, line2 = "", ""
            for word in words:
                if len(line1) + len(word) + 1 <= 20:
                    line1 = f"{line1} {word}".strip()
                else:
                    line2 = f"{line2} {word}".strip()

            draw.text((text_x, 42), line1, fill="#000000", font=font_name)
            y_after_name = 74
            if line2:
                draw.text((text_x, 72), line2[:22], fill="#000000", font=font_name)
                y_after_name = 108

            draw.text((text_x, y_after_name + 8), f"Fecha: {signed_at}", fill="#334155", font=font_meta)
            draw.text((text_x, y_after_name + 28), f"Lugar: {place_text[:36]}", fill="#334155", font=font_meta)

            return img

        box = None
        stamp_style = None
        if visible:
            if nx is not None and ny is not None and nw is not None and nh is not None:
                probe = fitz.open(stream=pdf_bytes, filetype="pdf")
                try:
                    safe_page = max(0, min(len(probe) - 1, page))
                    pw, ph = probe[safe_page].rect.width, probe[safe_page].rect.height
                finally:
                    probe.close()
                bx1 = max(0.0, nx) * pw
                bx2 = min(1.0, nx + nw) * pw
                by2 = ph - (max(0.0, ny) * ph)
                by1 = ph - (min(1.0, ny + nh) * ph)
                box = (bx1, min(by1, by2), bx2, max(by1, by2))
            else:
                box = (x1, y1, x2, y2)

            stamp_img = build_stamp_image()
            stamp_style = stamp.StaticStampStyle(
                background=images.PdfImage(stamp_img),
                background_opacity=1.0,
                border_width=0,
            )

        def run_sign(raw_pdf: bytes) -> bytes:
            writer = IncrementalPdfFileWriter(io.BytesIO(raw_pdf), strict=False)
            fields.append_signature_field(
                writer,
                sig_field_spec=SigFieldSpec(
                    sig_field_name=unique_field,
                    on_page=page,
                    box=box,
                ),
            )
            meta = signers.PdfSignatureMetadata(
                field_name=unique_field,
                reason=reason or None,
                location=location or None,
                md_algorithm="sha256",
            )
            out = io.BytesIO()
            pdf_signer = signers.PdfSigner(
                meta,
                signer=signer,
                timestamper=timestamper,
                stamp_style=stamp_style,
            )
            pdf_signer.sign_pdf(writer, output=out)
            return out.getvalue()

        try:
            signed_bytes = await asyncio.to_thread(run_sign, pdf_bytes)
        except Exception:
            normalized = fitz.open(stream=pdf_bytes, filetype="pdf")
            try:
                clean_bytes = normalized.tobytes(deflate=True)
            finally:
                normalized.close()
            signed_bytes = await asyncio.to_thread(run_sign, clean_bytes)

        return Response(
            content=signed_bytes,
            media_type="application/pdf",
            headers={"Content-Disposition": 'attachment; filename="signed.pdf"'},
        )
    except HTTPException:
        raise
    except Exception as exc:
        logger.exception("PAdES signing failed")
        raise HTTPException(status_code=422, detail="PAdES signing failed.") from exc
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
    pdf_bytes = await _read_limited(pdf)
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
    pdf_bytes = await _read_limited(pdf)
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
    pdf_bytes = await _read_limited(pdf)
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
    pdf_bytes = await _read_limited(pdf)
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
    pdf_bytes = await _read_limited(pdf)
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


@app.post("/compress")
async def compress_pdf(
    pdf: UploadFile = File(...),
    level: str = Form("recommended"),
) -> Response:
    pdf_bytes = await _read_limited(pdf)
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        if level in {"recommended", "extreme"}:
            quality = 55 if level == "extreme" else 78
            max_dim = 1200 if level == "extreme" else 1800
            seen_xrefs: set[int] = set()
            for page in doc:
                for img_info in page.get_images(full=True):
                    xref = img_info[0]
                    smask = img_info[1]
                    if xref in seen_xrefs or smask != 0:
                        continue
                    seen_xrefs.add(xref)
                    try:
                        base = doc.extract_image(xref)
                        raw = base.get("image")
                        if not raw:
                            continue
                        pil_img = Image.open(io.BytesIO(raw))
                        if pil_img.mode in ("RGBA", "LA", "P") and "transparency" in pil_img.info or pil_img.mode in ("RGBA", "LA"):
                            continue
                        if pil_img.mode != "RGB":
                            pil_img = pil_img.convert("RGB")
                        pil_img.thumbnail((max_dim, max_dim))
                        buf = io.BytesIO()
                        pil_img.save(buf, format="JPEG", quality=quality, optimize=True)
                        compressed = buf.getvalue()
                        if len(compressed) < len(raw):
                            page.replace_image(xref, stream=compressed)
                    except Exception:
                        continue
        out = doc.tobytes(garbage=4, deflate=True, clean=True)
        return Response(content=out, media_type="application/pdf")
    finally:
        doc.close()


@app.post("/repair")
async def repair_pdf(pdf: UploadFile = File(...)) -> Response:
    pdf_bytes = await _read_limited(pdf)
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        out = doc.tobytes(garbage=4, deflate=True, clean=True)
        return Response(content=out, media_type="application/pdf")
    finally:
        doc.close()


@app.post("/protect")
async def protect_pdf(
    pdf: UploadFile = File(...),
    user_password: str = Form(""),
    owner_password: str = Form(""),
    allow_print: bool = Form(True),
    allow_copy: bool = Form(False),
) -> Response:
    pdf_bytes = await _read_limited(pdf)
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        perms = fitz.PDF_PERM_ACCESSIBILITY
        if allow_print:
            perms |= fitz.PDF_PERM_PRINT
        if allow_copy:
            perms |= fitz.PDF_PERM_COPY
        owner = owner_password if owner_password else user_password
        out = doc.tobytes(
            encryption=fitz.PDF_ENCRYPT_AES_256,
            user_pw=user_password,
            owner_pw=owner,
            permissions=perms,
        )
        return Response(content=out, media_type="application/pdf")
    finally:
        doc.close()


@app.post("/unlock")
async def unlock_pdf(
    pdf: UploadFile = File(...),
    password: str = Form(""),
) -> Response:
    pdf_bytes = await _read_limited(pdf)
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        if doc.is_encrypted and not doc.authenticate(password):
            raise HTTPException(status_code=422, detail="Contraseña incorrecta para desbloquear el PDF.")
        out = doc.tobytes(encryption=fitz.PDF_ENCRYPT_NONE)
        return Response(content=out, media_type="application/pdf")
    finally:
        doc.close()


@app.post("/pdf-to-jpg")
async def pdf_to_jpg(
    pdf: UploadFile = File(...),
    dpi: int = Form(150),
) -> Response:
    pdf_bytes = await _read_limited(pdf)
    safe_dpi = max(72, min(300, dpi))
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        zip_buf = io.BytesIO()
        with zipfile.ZipFile(zip_buf, "w", zipfile.ZIP_DEFLATED) as zf:
            for idx, page in enumerate(doc, start=1):
                pix = page.get_pixmap(dpi=safe_dpi)
                zf.writestr(f"page-{idx}.jpg", pix.tobytes("jpeg"))
        return Response(
            content=zip_buf.getvalue(),
            media_type="application/zip",
            headers={"Content-Disposition": 'attachment; filename="paginas_jpg.zip"'},
        )
    finally:
        doc.close()


@app.post("/extract-text")
async def extract_text(pdf: UploadFile = File(...)) -> JSONResponse:
    pdf_bytes = await _read_limited(pdf)
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        text = "\n".join(page.get_text("text") for page in doc)
        return JSONResponse({"text": text})
    finally:
        doc.close()


@app.post("/edit/inspect")
async def edit_inspect(pdf: UploadFile = File(...)) -> JSONResponse:
    """
    Extracts editable text lines with normalized coordinates, font size,
    hex color, bold/italic flags, and sampled background color.
    """
    pdf_bytes = await _read_limited(pdf)
    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        items = []
        for page_idx, page in enumerate(doc, start=1):
            pw, ph = page.rect.width, page.rect.height
            if pw <= 0 or ph <= 0:
                continue
            pix = page.get_pixmap(dpi=72, alpha=False)
            data = page.get_text("dict")
            for block in data.get("blocks", []):
                if block.get("type") != 0:
                    continue
                for line in block.get("lines", []):
                    spans = line.get("spans", [])
                    if not spans:
                        continue
                    text = "".join(s.get("text", "") for s in spans)
                    if not text.strip():
                        continue
                    bbox = line.get("bbox", [0, 0, 0, 0])
                    first = spans[0]
                    color_int = int(first.get("color", 0))
                    r = (color_int >> 16) & 255
                    g = (color_int >> 8) & 255
                    b = color_int & 255
                    hex_color = f"#{r:02x}{g:02x}{b:02x}"
                    font_name = str(first.get("font", ""))
                    flags = int(first.get("flags", 0))
                    is_bold = bool(flags & 16) or "bold" in font_name.lower() or "black" in font_name.lower()
                    is_italic = bool(flags & 2) or "italic" in font_name.lower() or "oblique" in font_name.lower()

                    sx = max(0, min(pix.width - 1, int(bbox[0])))
                    sy = max(0, min(pix.height - 1, int(bbox[1])))
                    px = pix.pixel(sx, sy)
                    bg_hex = f"#{px[0]:02x}{px[1]:02x}{px[2]:02x}"

                    items.append({
                        "page": page_idx,
                        "text": text,
                        "x": bbox[0] / pw,
                        "y": bbox[1] / ph,
                        "width": max(0.01, (bbox[2] - bbox[0]) / pw),
                        "height": max(0.01, (bbox[3] - bbox[1]) / ph),
                        "fontSize": float(first.get("size", 12)),
                        "color": hex_color,
                        "bgColor": bg_hex,
                        "bold": is_bold,
                        "italic": is_italic,
                    })
        return JSONResponse({"items": items})
    finally:
        doc.close()


def _hex_to_rgb_tuple(hex_color: str) -> tuple[float, float, float]:
    clean = hex_color.lstrip("#").strip()
    if len(clean) != 6:
        return (0.0, 0.0, 0.0)
    try:
        return (
            int(clean[0:2], 16) / 255.0,
            int(clean[2:4], 16) / 255.0,
            int(clean[4:6], 16) / 255.0,
        )
    except ValueError:
        return (0.0, 0.0, 0.0)


@app.post("/edit/apply")
async def edit_apply(
    pdf: UploadFile = File(...),
    text_edits: str = Form("[]"),
    overlays: str = Form("[]"),
) -> Response:
    """
    Applies real text replacements (preserving background/vectors via PDF_REDACT_IMAGE_NONE)
    and transparent PNG overlays from Fabric.js without re-encoding original PDF colors.
    """
    import base64

    pdf_bytes = await _read_limited(pdf)
    try:
        edits = json.loads(text_edits)
        overlay_items = json.loads(overlays)
    except json.JSONDecodeError as exc:
        raise HTTPException(status_code=400, detail=f"Invalid JSON payload: {exc}") from exc

    doc = fitz.open(stream=pdf_bytes, filetype="pdf")
    try:
        edits_by_page: dict[int, list[dict]] = {}
        for item in edits:
            p_num = int(item.get("page", 0))
            if 1 <= p_num <= len(doc):
                edits_by_page.setdefault(p_num, []).append(item)

        for p_num, page_edits in edits_by_page.items():
            page = doc[p_num - 1]
            pw, ph = page.rect.width, page.rect.height
            for ed in page_edits:
                ox0 = float(ed["origX"]) * pw
                oy0 = float(ed["origY"]) * ph
                ox1 = ox0 + float(ed["origWidth"]) * pw
                oy1 = oy0 + float(ed["origHeight"]) * ph
                bg_rgb = _hex_to_rgb_tuple(str(ed.get("bgColor", "#ffffff")))
                page.add_redact_annot(fitz.Rect(ox0, oy0, ox1, oy1), fill=bg_rgb)

            page.apply_redactions(images=fitz.PDF_REDACT_IMAGE_NONE)

            for ed in page_edits:
                new_text = str(ed.get("text", ""))
                if not new_text.strip():
                    continue
                nx0 = float(ed["x"]) * pw
                ny0 = float(ed["y"]) * ph
                fontsize = max(6.0, float(ed.get("fontSize", 12)))
                fg_rgb = _hex_to_rgb_tuple(str(ed.get("color", "#000000")))
                bold = bool(ed.get("bold", False))
                italic = bool(ed.get("italic", False))
                fontname = "hebo" if (bold and not italic) else ("heit" if (italic and not bold) else ("hebi" if (bold and italic) else "helv"))
                baseline_y = ny0 + fontsize * 0.85
                page.insert_text(
                    fitz.Point(nx0, baseline_y),
                    new_text,
                    fontsize=fontsize,
                    fontname=fontname,
                    color=fg_rgb,
                )

        for ov in overlay_items:
            p_num = int(ov.get("page", 0))
            data_url = str(ov.get("imageDataUrl", ""))
            if 1 <= p_num <= len(doc) and data_url.startswith("data:image/png;base64,"):
                raw_png = base64.b64decode(data_url.split(",", 1)[1])
                page = doc[p_num - 1]
                page.insert_image(page.rect, stream=raw_png, overlay=True)

        out = doc.tobytes(garbage=3, deflate=True)
        return Response(
            content=out,
            media_type="application/pdf",
            headers={"Content-Disposition": 'attachment; filename="editado.pdf"'},
        )
    finally:
        doc.close()
