import io
import os
import tempfile
from typing import Optional

from fastapi import FastAPI, File, Form, HTTPException, UploadFile
from fastapi.responses import Response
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
