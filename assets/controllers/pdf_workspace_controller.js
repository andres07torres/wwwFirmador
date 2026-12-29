import { Controller } from '@hotwired/stimulus';
import * as pdfjsLib from 'pdfjs-dist';
import pdfWorkerUrl from 'pdfjs-dist/build/pdf.worker.min.mjs?url';

pdfjsLib.GlobalWorkerOptions.workerSrc = pdfWorkerUrl;

const TOOL_CONFIG = {
    merge: {
        title: 'Unir PDF',
        description: 'Combina dos o más archivos PDF en el orden seleccionado.',
        endpoint: '/api/pdf/merge',
        multi: true,
        outputName: 'unido.pdf',
    },
    split: {
        title: 'Dividir PDF',
        description: 'Extrae un rango de páginas o separa cada página en un ZIP.',
        endpoint: '/api/pdf/split',
        multi: false,
        outputName: 'dividido.pdf',
    },
    reorder: {
        title: 'Ordenar PDF',
        description: 'Arrastra las miniaturas en la vista previa para definir el nuevo orden.',
        endpoint: '/api/pdf/reorder',
        multi: false,
        outputName: 'ordenado.pdf',
    },
    rotate: {
        title: 'Rotar PDF',
        description: 'Rota páginas específicas o el documento completo.',
        endpoint: '/api/pdf/rotate',
        multi: false,
        outputName: 'rotado.pdf',
    },
    compress: {
        title: 'Comprimir PDF',
        description: 'Reduce el peso del archivo mediante Ghostscript.',
        endpoint: '/api/pdf/compress',
        multi: false,
        outputName: 'comprimido.pdf',
    },
    sign: {
        title: 'Firmar PDF (PAdES)',
        description: 'Aplica firma digital PAdES con certificado .p12/.pfx y sellado TSA opcional.',
        endpoint: '/api/sign/pades',
        multi: false,
        outputName: 'firmado.pdf',
    },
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
    ];

    connect() {
        this.currentTool = 'merge';
        this.draggedEl = null;
    }

    selectTool(event) {
        const tool = event.currentTarget.dataset.tool;
        if (!TOOL_CONFIG[tool]) {
            return;
        }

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

        this.statusTarget.textContent = '';
    }

    async previewFile(event) {
        const file = event.target.files?.[0];
        this.thumbnailsTarget.innerHTML = '';
        if (!file) {
            return;
        }

        try {
            const buffer = await file.arrayBuffer();
            const pdf = await pdfjsLib.getDocument({ data: buffer }).promise;
            const order = [];

            for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
                const page = await pdf.getPage(pageNum);
                const viewport = page.getViewport({ scale: 0.3 });

                const card = document.createElement('div');
                card.className = 'thumb-card';
                card.draggable = true;
                card.dataset.page = String(pageNum);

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
        } catch (err) {
            this.statusTarget.textContent = `No se pudo previsualizar el PDF: ${err.message}`;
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
        const cfg = TOOL_CONFIG[this.currentTool];
        const formData = new FormData(this.formTarget);

        if (this.currentTool === 'sign') {
            const pdfFile = formData.get('file');
            if (pdfFile instanceof File && pdfFile.size > 0) {
                formData.set('pdf', pdfFile);
            }
            formData.delete('file');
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
