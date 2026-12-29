import { Controller } from '@hotwired/stimulus';
import * as pdfjsLib from 'pdfjs-dist';
import pdfWorkerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';
import { Canvas, IText, PencilBrush, Rect } from 'fabric';
import { PDFDocument } from 'pdf-lib';

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl;

const TOOL_CONFIG = {
    merge: { title: 'Unir PDF', description: 'Combina dos o más archivos PDF en el orden seleccionado.', endpoint: '/api/pdf/merge', multi: true, outputName: 'unido.pdf' },
    split: { title: 'Dividir PDF', description: 'Extrae un rango de páginas o separa cada página en un ZIP.', endpoint: '/api/pdf/split', multi: false, outputName: 'dividido.pdf' },
    reorder: { title: 'Ordenar PDF', description: 'Arrastra las miniaturas en la vista previa para definir el nuevo orden.', endpoint: '/api/pdf/reorder', multi: false, outputName: 'ordenado.pdf' },
    rotate: { title: 'Rotar PDF', description: 'Rota páginas específicas o el documento completo.', endpoint: '/api/pdf/rotate', multi: false, outputName: 'rotado.pdf' },
    compress: { title: 'Comprimir PDF', description: 'Reduce el peso del archivo mediante Ghostscript.', endpoint: '/api/pdf/compress', multi: false, outputName: 'comprimido.pdf' },
    edit: { title: 'Editar PDF', description: 'Añade textos y trazos sobre las páginas y estámpalos en el PDF.', endpoint: '/api/pdf/edit', multi: false, outputName: 'editado.pdf' },
    watermark: { title: 'Marca de agua', description: 'Inserta texto o logotipo con opacidad, ángulo y posición.', endpoint: '/api/pdf/watermark', multi: false, outputName: 'marca_agua.pdf' },
    pageNumbers: { title: 'Números de página', description: 'Añade numeración configurable en cada página.', endpoint: '/api/pdf/page-numbers', multi: false, outputName: 'numerado.pdf' },
    forms: { title: 'Formularios PDF', description: 'Detecta campos AcroForm con pdf-lib, rellénalos o crea nuevos campos.', endpoint: '/api/pdf/forms/fill', multi: false, outputName: 'formulario.pdf' },
    protect: { title: 'Proteger PDF', description: 'Cifra el PDF con AES-256 y restricciones de impresión o copia.', endpoint: '/api/pdf/protect', multi: false, outputName: 'protegido.pdf' },
    unlock: { title: 'Desbloquear PDF', description: 'Elimina la contraseña de un PDF protegido.', endpoint: '/api/pdf/unlock', multi: false, outputName: 'desbloqueado.pdf' },
    redact: { title: 'Censurar PDF', description: 'Censura real: elimina texto y gráficos bajo las áreas marcadas.', endpoint: '/api/pdf/redact', multi: false, outputName: 'censurado.pdf' },
    sign: { title: 'Firmar PDF (PAdES)', description: 'Aplica firma digital PAdES con certificado .p12/.pfx y sellado TSA opcional.', endpoint: '/api/sign/pades', multi: false, outputName: 'firmado.pdf' },
};

export default class extends Controller {
    static targets = [
        'toolTitle',
        'toolDescription',
        'form',
        'multiFileGroup',
        'singleFileGroup',
        'orderInput',
        'submitBtn',
        'status',
        'thumbnails',
        'canvasStage',
        'pdfCanvas',
        'fabricCanvas',
        'pageNav',
        'pageIndicator',
        'drawModeBtn',
        'editorColor',
        'formsList',
    ];

    connect() {
        this.currentTool = 'merge';
        this.draggedEl = null;
        this.pdfDoc = null;
        this.currentFile = null;
        this.currentPage = 1;
        this.fabric = null;
        this.pageEdits = new Map();
        this.pageRedactions = new Map();
    }

    selectTool(event) {
        const tool = event.currentTarget.dataset.tool;
        if (!TOOL_CONFIG[tool]) {
            return;
        }

        this.saveCurrentPageState();
        this.currentTool = tool;
        const cfg = TOOL_CONFIG[tool];

        this.element.querySelectorAll('.tool-tab').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.tool === tool);
        });

        this.toolTitleTarget.textContent = cfg.title;
        this.toolDescriptionTarget.textContent = cfg.description;
        this.multiFileGroupTarget.classList.toggle('is-hidden', !cfg.multi);
        this.singleFileGroupTarget.classList.toggle('is-hidden', cfg.multi);

        this.element.querySelectorAll('[data-tool-field]').forEach((el) => {
            el.classList.toggle('is-hidden', el.dataset.toolField !== tool);
        });

        const showStage = (tool === 'edit' || tool === 'redact') && this.pdfDoc !== null;
        this.canvasStageTarget.classList.toggle('is-hidden', !showStage);
        this.pageNavTarget.classList.toggle('is-hidden', !showStage);
        if (showStage) {
            this.renderInteractivePage(this.currentPage);
        }

        this.statusTarget.textContent = '';
    }

    async previewFile(event) {
        const file = event.target.files?.[0];
        this.thumbnailsTarget.innerHTML = '';
        this.formsListTarget.innerHTML = '';
        this.pageEdits.clear();
        this.pageRedactions.clear();
        this.currentFile = file || null;
        this.pdfDoc = null;

        if (!file) {
            this.canvasStageTarget.classList.add('is-hidden');
            this.pageNavTarget.classList.add('is-hidden');
            return;
        }

        try {
            const buffer = await file.arrayBuffer();
            const pdf = await pdfjsLib.getDocument({ data: buffer }).promise;
            this.pdfDoc = pdf;
            this.currentPage = 1;
            const order = [];

            for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
                const page = await pdf.getPage(pageNum);
                const viewport = page.getViewport({ scale: 0.28 });

                const card = document.createElement('div');
                card.className = 'thumb-card';
                card.draggable = true;
                card.dataset.page = String(pageNum);

                card.addEventListener('click', () => {
                    if (this.currentTool === 'edit' || this.currentTool === 'redact') {
                        this.saveCurrentPageState();
                        this.currentPage = pageNum;
                        this.renderInteractivePage(pageNum);
                    }
                });
                card.addEventListener('dragstart', () => {
                    this.draggedEl = card;
                    card.classList.add('is-dragging');
                });
                card.addEventListener('dragend', () => {
                    card.classList.remove('is-dragging');
                    this.draggedEl = null;
                    this.syncOrderInput();
                });
                card.addEventListener('dragover', (e) => {
                    e.preventDefault();
                    if (this.draggedEl && this.draggedEl !== card) {
                        const rect = card.getBoundingClientRect();
                        const after = e.clientX - rect.left > rect.width / 2;
                        card.parentNode.insertBefore(this.draggedEl, after ? card.nextSibling : card);
                    }
                });

                const canvas = document.createElement('canvas');
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;

                const label = document.createElement('span');
                label.textContent = `Pág. ${pageNum}`;
                card.appendChild(canvas);
                card.appendChild(label);
                this.thumbnailsTarget.appendChild(card);
                order.push(pageNum);
            }

            if (this.hasOrderInputTarget) {
                this.orderInputTarget.value = order.join(',');
            }

            if (this.currentTool === 'edit' || this.currentTool === 'redact') {
                this.canvasStageTarget.classList.remove('is-hidden');
                this.pageNavTarget.classList.remove('is-hidden');
                await this.renderInteractivePage(1);
            }
        } catch (err) {
            this.statusTarget.textContent = `No se pudo previsualizar el PDF: ${err.message}`;
        }
    }

    async renderInteractivePage(pageNum) {
        if (!this.pdfDoc) {
            return;
        }
        const page = await this.pdfDoc.getPage(pageNum);
        const viewport = page.getViewport({ scale: 1.2 });

        const bg = this.pdfCanvasTarget;
        bg.width = viewport.width;
        bg.height = viewport.height;
        await page.render({ canvasContext: bg.getContext('2d'), viewport }).promise;

        this.pageIndicatorTarget.textContent = `${pageNum} / ${this.pdfDoc.numPages}`;

        if (this.fabric) {
            this.fabric.dispose();
        }
        this.fabricCanvasTarget.width = viewport.width;
        this.fabricCanvasTarget.height = viewport.height;
        this.fabric = new Canvas(this.fabricCanvasTarget, {
            width: viewport.width,
            height: viewport.height,
            selection: true,
        });
        this.fabric.freeDrawingBrush = new PencilBrush(this.fabric);
        this.fabric.freeDrawingBrush.color = this.editorColorTarget?.value || '#b91c1c';
        this.fabric.freeDrawingBrush.width = 2;

        const savedJson = this.currentTool === 'redact'
            ? this.pageRedactions.get(pageNum)?.json
            : this.pageEdits.get(pageNum)?.json;

        if (savedJson) {
            await this.fabric.loadFromJSON(savedJson);
            this.fabric.renderAll();
        }
    }

    saveCurrentPageState() {
        if (!this.fabric || !this.pdfDoc) {
            return;
        }
        const json = this.fabric.toJSON();
        if (this.currentTool === 'redact') {
            const w = this.fabric.getWidth();
            const h = this.fabric.getHeight();
            const boxes = this.fabric.getObjects().map((obj) => {
                const bound = obj.getBoundingRect();
                return {
                    page: this.currentPage,
                    x: Math.max(0, bound.left / w),
                    y: Math.max(0, bound.top / h),
                    width: Math.min(1, bound.width / w),
                    height: Math.min(1, bound.height / h),
                };
            });
            this.pageRedactions.set(this.currentPage, { json, boxes });
        } else if (this.currentTool === 'edit') {
            if (this.fabric.getObjects().length > 0) {
                this.pageEdits.set(this.currentPage, {
                    json,
                    imageDataUrl: this.fabric.toDataURL({ format: 'png' }),
                });
            } else {
                this.pageEdits.delete(this.currentPage);
            }
        }
    }

    prevPage() {
        if (this.pdfDoc && this.currentPage > 1) {
            this.saveCurrentPageState();
            this.currentPage -= 1;
            this.renderInteractivePage(this.currentPage);
        }
    }

    nextPage() {
        if (this.pdfDoc && this.currentPage < this.pdfDoc.numPages) {
            this.saveCurrentPageState();
            this.currentPage += 1;
            this.renderInteractivePage(this.currentPage);
        }
    }

    addTextObject() {
        if (!this.fabric) {
            return;
        }
        const text = new IText('Texto editable', {
            left: 50,
            top: 50,
            fontSize: 20,
            fill: this.editorColorTarget?.value || '#b91c1c',
        });
        this.fabric.add(text);
        this.fabric.setActiveObject(text);
    }

    toggleDrawMode() {
        if (!this.fabric) {
            return;
        }
        this.fabric.isDrawingMode = !this.fabric.isDrawingMode;
        if (this.fabric.freeDrawingBrush) {
            this.fabric.freeDrawingBrush.color = this.editorColorTarget?.value || '#b91c1c';
        }
        this.drawModeBtnTarget.textContent = `Trazo libre: ${this.fabric.isDrawingMode ? 'ON' : 'OFF'}`;
    }

    addRedactionBox() {
        if (!this.fabric) {
            return;
        }
        const rect = new Rect({
            left: 60,
            top: 60,
            width: 180,
            height: 36,
            fill: '#000000',
            opacity: 0.85,
        });
        this.fabric.add(rect);
        this.fabric.setActiveObject(rect);
    }

    clearCanvas() {
        if (!this.fabric) {
            return;
        }
        this.fabric.clear();
        this.pageEdits.delete(this.currentPage);
        this.pageRedactions.delete(this.currentPage);
    }

    async inspectFormFields() {
        if (!this.currentFile) {
            this.statusTarget.textContent = 'Primero selecciona un archivo PDF.';
            return;
        }
        this.formsListTarget.innerHTML = '';
        try {
            const bytes = await this.currentFile.arrayBuffer();
            const pdfDoc = await PDFDocument.load(bytes, { ignoreEncryption: true });
            const fields = pdfDoc.getForm().getFields();

            if (fields.length === 0) {
                this.formsListTarget.innerHTML = '<p class="hint-text">No se detectaron campos AcroForm en este PDF. Puedes crear nuevos abajo.</p>';
                return;
            }

            fields.forEach((field) => {
                const row = document.createElement('div');
                row.className = 'form-field-row';
                const label = document.createElement('label');
                label.textContent = field.getName();
                const input = document.createElement('input');
                input.type = 'text';
                input.dataset.formFieldName = field.getName();
                input.placeholder = 'Nuevo valor';
                row.appendChild(label);
                row.appendChild(input);
                this.formsListTarget.appendChild(row);
            });
        } catch (err) {
            this.statusTarget.textContent = `Error al inspeccionar campos: ${err.message}`;
        }
    }

    syncOrderInput() {
        if (!this.hasOrderInputTarget) {
            return;
        }
        const pages = [...this.thumbnailsTarget.querySelectorAll('.thumb-card')].map((el) => el.dataset.page);
        this.orderInputTarget.value = pages.join(',');
    }

    async submit(event) {
        event.preventDefault();
        this.saveCurrentPageState();
        const cfg = TOOL_CONFIG[this.currentTool];
        const formData = new FormData(this.formTarget);

        if (this.currentTool === 'sign') {
            const pdfFile = formData.get('file');
            if (pdfFile instanceof File && pdfFile.size > 0) {
                formData.set('pdf', pdfFile);
            }
            formData.delete('file');
        } else if (this.currentTool === 'edit') {
            const overlays = [];
            this.pageEdits.forEach((val, page) => {
                overlays.push({ page, imageDataUrl: val.imageDataUrl });
            });
            formData.set('overlays', JSON.stringify(overlays));
        } else if (this.currentTool === 'redact') {
            const allBoxes = [];
            this.pageRedactions.forEach((val) => {
                allBoxes.push(...val.boxes);
            });
            formData.set('redactions', JSON.stringify(allBoxes));
        } else if (this.currentTool === 'forms') {
            const values = {};
            this.formsListTarget.querySelectorAll('[data-form-field-name]').forEach((input) => {
                if (input.value !== '') {
                    values[input.dataset.formFieldName] = input.value;
                }
            });
            formData.set('values', JSON.stringify(values));
            const rawNew = (formData.get('new_fields') || '').toString().trim();
            formData.set('new_fields', rawNew || '[]');
        }

        this.submitBtnTarget.disabled = true;
        this.statusTarget.textContent = 'Procesando documento...';

        try {
            const response = await fetch(cfg.endpoint, {
                method: 'POST',
                body: formData,
            });

            if (!response.ok) {
                const payload = await response.json().catch(() => ({}));
                throw new Error(payload.error || `Error HTTP ${response.status}`);
            }

            const blob = await response.blob();
            const disposition = response.headers.get('Content-Disposition') || '';
            const match = disposition.match(/filename="?([^"]+)"?/i);
            const filename = match ? match[1] : cfg.outputName;

            const url = URL.createObjectURL(blob);
            const link = document.createElement('a');
            link.href = url;
            link.download = filename;
            document.body.appendChild(link);
            link.click();
            link.remove();
            URL.revokeObjectURL(url);

            this.statusTarget.textContent = `Listo: ${filename}`;
        } catch (err) {
            this.statusTarget.textContent = `Error: ${err.message}`;
        } finally {
            this.submitBtnTarget.disabled = false;
        }
    }
}
