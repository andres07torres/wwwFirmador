import { Controller } from '@hotwired/stimulus';
import * as pdfjsLib from 'pdfjs-dist';
import { Canvas, IText, PencilBrush, Rect, Textbox } from 'fabric';
import { PDFDocument } from 'pdf-lib';

pdfjsLib.GlobalWorkerOptions.workerSrc = '/js/pdf.worker.min.js';

const TOOL_CONFIG = {
    merge: { title: 'Unir PDF', description: 'Combina dos o más archivos PDF en el orden seleccionado.', endpoint: '/api/pdf/merge', fileMode: 'multi', outputName: 'unido.pdf' },
    split: { title: 'Dividir PDF', description: 'Extrae un rango de páginas o separa cada página en un ZIP.', endpoint: '/api/pdf/split', fileMode: 'single', outputName: 'dividido.pdf' },
    reorder: { title: 'Ordenar PDF', description: 'Arrastra las miniaturas en la vista previa para definir el nuevo orden.', endpoint: '/api/pdf/reorder', fileMode: 'single', outputName: 'ordenado.pdf' },
    rotate: { title: 'Rotar PDF', description: 'Rota páginas específicas o el documento completo.', endpoint: '/api/pdf/rotate', fileMode: 'single', outputName: 'rotado.pdf' },
    crop: { title: 'Recortar PDF', description: 'Ajusta el CropBox de una página o de todo el documento.', endpoint: '/api/pdf/crop', fileMode: 'single', outputName: 'recortado.pdf' },
    compress: { title: 'Comprimir PDF', description: 'Reduce el peso del archivo manteniendo la legibilidad.', endpoint: '/api/pdf/compress', fileMode: 'single', outputName: 'comprimido.pdf' },
    protect: { title: 'Proteger PDF', description: 'Cifra el PDF con AES-256 y restricciones de impresión o copia.', endpoint: '/api/pdf/protect', fileMode: 'single', outputName: 'protegido.pdf' },
    unlock: { title: 'Desbloquear PDF', description: 'Elimina la contraseña de un PDF protegido.', endpoint: '/api/pdf/unlock', fileMode: 'single', outputName: 'desbloqueado.pdf' },
    repair: { title: 'Reparar PDF', description: 'Reconstruye tablas XREF y recupera páginas de PDFs dañados.', endpoint: '/api/pdf/repair', fileMode: 'single', outputName: 'reparado.pdf' },
    pdfa: { title: 'PDF a PDF/A', description: 'Convierte al estándar ISO de archivo a largo plazo.', endpoint: '/api/pdf/pdfa', fileMode: 'single', outputName: 'archivo_pdfa.pdf' },
    redact: { title: 'Censurar PDF', description: 'Censura real: elimina texto y gráficos bajo las áreas marcadas.', endpoint: '/api/pdf/redact', fileMode: 'single', outputName: 'censurado.pdf' },
    edit: { title: 'Editar PDF', description: 'Añade textos y trazos sobre las páginas y estámpalos en el PDF.', endpoint: '/api/pdf/edit', fileMode: 'single', outputName: 'editado.pdf' },
    watermark: { title: 'Marca de agua', description: 'Inserta texto o logotipo con opacidad, ángulo y posición.', endpoint: '/api/pdf/watermark', fileMode: 'single', outputName: 'marca_agua.pdf' },
    pageNumbers: { title: 'Números de página', description: 'Añade numeración configurable en cada página.', endpoint: '/api/pdf/page-numbers', fileMode: 'single', outputName: 'numerado.pdf' },
    forms: { title: 'Formularios PDF', description: 'Detecta campos de formulario existentes, rellénalos o crea nuevos campos.', endpoint: '/api/pdf/forms/fill', fileMode: 'single', outputName: 'formulario.pdf' },
    officeToPdf: { title: 'Office → PDF', description: 'Convierte Word, Excel o PowerPoint a PDF respetando el diseño.', endpoint: '/api/pdf/office-to-pdf', fileMode: 'none', outputName: 'convertido.pdf' },
    pdfToOffice: { title: 'PDF → Office', description: 'Convierte un PDF a Word (.docx), Excel (.xlsx) o PowerPoint (.pptx).', endpoint: '/api/pdf/pdf-to-office', fileMode: 'single', outputName: 'convertido.docx' },
    htmlToPdf: { title: 'HTML / URL → PDF', description: 'Renderiza una URL o código HTML moderno a PDF.', endpoint: '/api/pdf/html-to-pdf', fileMode: 'none', outputName: 'web.pdf' },
    pdfToJpg: { title: 'PDF → JPG', description: 'Convierte cada página del PDF en imágenes JPG dentro de un ZIP.', endpoint: '/api/pdf/pdf-to-jpg', fileMode: 'single', outputName: 'paginas_jpg.zip' },
    imagesToPdf: { title: 'JPG → PDF', description: 'Empaqueta una o varias imágenes JPG/PNG en un PDF.', endpoint: '/api/pdf/images-to-pdf', fileMode: 'none', outputName: 'imagenes.pdf' },
    scanner: { title: 'Escáner a PDF', description: 'Captura páginas desde tu cámara y genera un PDF.', endpoint: '/api/pdf/images-to-pdf', fileMode: 'none', outputName: 'escaneado.pdf' },
    ocr: { title: 'OCR PDF', description: 'Añade una capa de texto buscable a PDFs escaneados.', endpoint: '/api/pdf/ocr', fileMode: 'single', outputName: 'ocr_buscable.pdf' },
    compare: { title: 'Comparar PDF', description: 'Compara el texto extraído entre dos versiones de un PDF.', endpoint: '/api/pdf/compare', fileMode: 'none', outputName: 'diff.json' },
    sign: { title: 'Firmar PDF (PAdES)', description: 'Aplica firma digital PAdES con certificado .p12/.pfx y sellado TSA opcional.', endpoint: '/api/sign/pades', fileMode: 'single', outputName: 'firmado.pdf' },
};

export default class extends Controller {
    static values = {
        initialTool: { type: String, default: 'merge' },
    };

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
        'scannerVideo',
        'scanCount',
        'compareResult',
        'mobileNav',
        'backToTop',
        'dropzone',
        'fileLabel',
        'previewArea',
        'appsMenu',
        'initialStage',
        'activeStage',
        'sidebarTitle',
        'submitLabel',
        'addMoreWrap',
        'fileCountBadge',
        'mergeHint',
        'zoomModal',
        'zoomCanvas',
        'signVisibleCheck',
        'stageMain',
        'zoomLabel',
        'doneStage',
        'doneTableBody',
        'splitRangeInput',
        'compareStage',
        'compareCanvasA',
        'compareCanvasB',
        'comparePageIndicator',
        'compareDiffBadge',
        'compareLabelA',
        'compareLabelB',
    ];

    connect() {
        this.currentTool = 'merge';
        this.draggedEl = null;
        this.pdfDoc = null;
        this.currentFile = null;
        this.currentPage = 1;
        this.imageItems = [];
        this.compareDocA = null;
        this.compareDocB = null;
        this.comparePage = 1;
        this.stageScale = 1.0;
        this.fabric = null;
        this.pageEdits = new Map();
        this.pageRedactions = new Map();
        this.detectedTextItems = [];
        this.modifiedTextEdits = new Map();
        this.signaturePlacement = null;
        this.capturedScans = [];
        this.mergeFiles = [];
        this.processedFiles = [];
        this.allowUnload = false;
        this.cameraStream = null;
        this.onScroll = this.handleScroll.bind(this);
        this.onNavClick = this.handleDocumentLinkClick.bind(this);
        this.onBeforeUnload = this.handleBeforeUnload.bind(this);
        window.addEventListener('scroll', this.onScroll, { passive: true });
        document.addEventListener('click', this.onNavClick, true);
        window.addEventListener('beforeunload', this.onBeforeUnload);
        if (this.hasToolTitleTarget && TOOL_CONFIG[this.initialToolValue]) {
            this.applyTool(this.initialToolValue);
        }
    }

    initialToolValueChanged() {
        if (this.hasToolTitleTarget && TOOL_CONFIG[this.initialToolValue]) {
            this.applyTool(this.initialToolValue);
        }
    }

    disconnect() {
        window.removeEventListener('scroll', this.onScroll);
        document.removeEventListener('click', this.onNavClick, true);
        window.removeEventListener('beforeunload', this.onBeforeUnload);
    }

    hasLoadedFiles() {
        return Boolean(this.currentFile) || this.mergeFiles.length > 0 || this.capturedScans.length > 0;
    }

    handleDocumentLinkClick(event) {
        if (!this.hasToolTitleTarget || !this.hasLoadedFiles() || this.allowUnload) {
            return;
        }
        const link = event.target.closest('a[href]');
        if (!link || link.hasAttribute('download') || link.getAttribute('href')?.startsWith('#')) {
            return;
        }
        if (!window.confirm('Tienes archivos colocados. ¿Deseas continuar?')) {
            event.preventDefault();
            event.stopPropagation();
            return;
        }
        this.allowUnload = true;
    }

    handleBeforeUnload(event) {
        if (this.hasToolTitleTarget && this.hasLoadedFiles() && !this.allowUnload) {
            event.preventDefault();
            event.returnValue = '';
        }
    }

    handleScroll() {
        if (this.hasBackToTopTarget) {
            this.backToTopTarget.classList.toggle('is-hidden', window.scrollY < 320);
        }
    }

    toggleMobileMenu() {
        if (this.hasMobileNavTarget) {
            this.mobileNavTarget.classList.toggle('is-open');
        }
    }

    toggleAppsMenu(event) {
        event.stopPropagation();
        if (this.hasAppsMenuTarget) {
            this.appsMenuTarget.classList.toggle('is-open');
        }
    }

    toggleDropdown(event) {
        event.stopPropagation();
        const dropdown = event.currentTarget.closest('.nav-dropdown');
        if (dropdown) {
            dropdown.classList.toggle('is-open');
        }
    }

    scrollToTop() {
        window.scrollTo({ top: 0, behavior: 'smooth' });
    }

    selectTool(event) {
        const tool = event.currentTarget.dataset.tool;
        this.applyTool(tool);
    }

    applyTool(tool) {
        if (!TOOL_CONFIG[tool] || !this.hasToolTitleTarget) {
            return;
        }

        this.saveCurrentPageState();
        this.currentTool = tool;
        const cfg = TOOL_CONFIG[tool];

        this.element.querySelectorAll('.tool-tab').forEach((btn) => {
            btn.classList.toggle('is-active', btn.dataset.tool === tool);
        });

        if (this.hasDoneStageTarget) {
            this.doneStageTarget.classList.add('is-hidden');
        }
        this.toolTitleTarget.textContent = cfg.title;
        this.toolDescriptionTarget.textContent = cfg.description;
        if (this.hasSidebarTitleTarget) {
            this.sidebarTitleTarget.textContent = cfg.title;
        }
        if (this.hasSubmitLabelTarget) {
            this.submitLabelTarget.textContent = cfg.title;
        }
        if (this.hasAddMoreWrapTarget) {
            this.addMoreWrapTarget.classList.toggle('is-hidden', cfg.fileMode !== 'multi');
        }
        if (this.hasInitialStageTarget && this.hasActiveStageTarget) {
            const skipInitial = cfg.fileMode === 'none';
            this.initialStageTarget.classList.toggle('is-hidden', skipInitial);
            this.activeStageTarget.classList.toggle('is-hidden', !skipInitial);
        }
        if (this.hasDropzoneTarget) {
            this.dropzoneTarget.classList.toggle('is-hidden', cfg.fileMode === 'none');
        }
        this.multiFileGroupTarget.classList.toggle('is-hidden', cfg.fileMode !== 'multi');
        this.singleFileGroupTarget.classList.toggle('is-hidden', cfg.fileMode !== 'single');

        this.element.querySelectorAll('[data-tool-field]').forEach((el) => {
            const isActive = el.dataset.toolField === tool;
            el.classList.toggle('is-hidden', !isActive);
            el.querySelectorAll('input, select, textarea').forEach((field) => {
                field.disabled = !isActive;
            });
        });

        const showCompare = tool === 'compare';
        if (this.hasThumbnailsTarget) {
            this.thumbnailsTarget.classList.toggle('is-hidden', showCompare);
        }
        if (this.hasCompareStageTarget) {
            this.compareStageTarget.classList.toggle('is-hidden', !showCompare);
        }

        const showStage = (tool === 'edit' || tool === 'redact' || tool === 'sign') && this.pdfDoc !== null;
        if (this.hasStageMainTarget) {
            this.stageMainTarget.classList.toggle('is-hidden', !showStage);
        }
        this.canvasStageTarget.classList.toggle('is-hidden', !showStage);
        this.pageNavTarget.classList.toggle('is-hidden', !showStage);
        if (showStage) {
            this.renderInteractivePage(this.currentPage);
        }

        this.compareResultTarget.classList.add('is-hidden');
        this.statusTarget.textContent = '';
    }

    async onFileSelected(event) {
        const files = [...(event.target.files || [])];
        this.mergeFiles = files;
        await this.renderMergeThumbnails();
    }

    async appendMergeFiles(event) {
        const extra = [...(event.target.files || [])];
        if (extra.length > 0) {
            this.mergeFiles = [...this.mergeFiles, ...extra];
            await this.renderMergeThumbnails();
        }
        event.target.value = '';
    }

    async renderMergeThumbnails() {
        const files = this.mergeFiles;
        if (this.hasFileLabelTarget) {
            this.fileLabelTarget.textContent = files.length > 0
                ? `${files.length} archivo(s) seleccionado(s)`
                : 'o arrastra y suelta el PDF aquí';
        }
        if (this.hasFileCountBadgeTarget) {
            this.fileCountBadgeTarget.textContent = String(files.length);
        }
        if (this.hasMergeHintTarget) {
            this.mergeHintTarget.classList.toggle('is-hidden', files.length >= 2);
        }
        this.thumbnailsTarget.innerHTML = '';
        if (files.length === 0) {
            if (this.hasInitialStageTarget && this.hasActiveStageTarget) {
                this.initialStageTarget.classList.remove('is-hidden');
                this.activeStageTarget.classList.add('is-hidden');
            }
            return;
        }
        if (this.hasInitialStageTarget && this.hasActiveStageTarget) {
            this.initialStageTarget.classList.add('is-hidden');
            this.activeStageTarget.classList.remove('is-hidden');
        }
        files.forEach(async (file, index) => {
            const card = document.createElement('div');
            card.className = 'thumb-card';
            card.draggable = true;
            card.dataset.index = String(index);

            card.addEventListener('dragstart', () => {
                this.draggedEl = card;
                card.classList.add('is-dragging');
            });
            card.addEventListener('dragend', () => {
                card.classList.remove('is-dragging');
                this.draggedEl = null;
                const newOrder = [...this.thumbnailsTarget.querySelectorAll('.thumb-card')].map((el) => Number(el.dataset.index));
                this.mergeFiles = newOrder.map((i) => files[i]).filter(Boolean);
                this.renderMergeThumbnails();
            });
            card.addEventListener('dragover', (e) => {
                e.preventDefault();
                if (this.draggedEl && this.draggedEl !== card) {
                    const rect = card.getBoundingClientRect();
                    const after = e.clientX - rect.left > rect.width / 2;
                    card.parentNode.insertBefore(this.draggedEl, after ? card.nextSibling : card);
                }
            });

            const tooltip = document.createElement('div');
            tooltip.className = 'thumb-tooltip';
            const sizeKb = (file.size / 1024).toFixed(2);
            tooltip.textContent = `${sizeKb} KB`;
            card.appendChild(tooltip);

            const actions = document.createElement('div');
            actions.className = 'thumb-actions';

            const zoomBtn = document.createElement('button');
            zoomBtn.type = 'button';
            zoomBtn.className = 'thumb-action-btn';
            zoomBtn.title = 'Ampliar vista previa';
            zoomBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>';
            zoomBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.openZoom(file);
            });

            const rotateBtn = document.createElement('button');
            rotateBtn.type = 'button';
            rotateBtn.className = 'thumb-action-btn';
            rotateBtn.title = 'Rotar 90°';
            rotateBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>';
            let rotation = 0;

            const previewBox = document.createElement('div');
            previewBox.className = 'thumb-preview-box';

            const renderPageCanvas = async (pdfDoc) => {
                const page = await pdfDoc.getPage(1);
                const totalRot = ((page.rotate || 0) + rotation) % 360;
                const baseVp = page.getViewport({ scale: 1, rotation: totalRot });
                const fitScale = Math.min(130 / baseVp.width, 165 / baseVp.height);
                const viewport = page.getViewport({ scale: fitScale, rotation: totalRot });
                let canvas = previewBox.querySelector('canvas');
                if (!canvas) {
                    canvas = document.createElement('canvas');
                    previewBox.appendChild(canvas);
                }
                canvas.width = viewport.width;
                canvas.height = viewport.height;
                await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
            };

            let loadedPdf = null;
            rotateBtn.addEventListener('click', async (e) => {
                e.stopPropagation();
                rotation = (rotation + 90) % 360;
                if (loadedPdf) {
                    await renderPageCanvas(loadedPdf);
                }
            });

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'thumb-action-btn';
            removeBtn.title = 'Quitar archivo';
            removeBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18M6 6l12 12"/></svg>';
            removeBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.mergeFiles.splice(index, 1);
                this.renderMergeThumbnails();
            });

            actions.appendChild(zoomBtn);
            actions.appendChild(rotateBtn);
            actions.appendChild(removeBtn);
            card.appendChild(actions);
            card.appendChild(previewBox);

            const label = document.createElement('span');
            label.textContent = file.name;
            label.title = file.name;
            card.appendChild(label);
            this.thumbnailsTarget.appendChild(card);

            try {
                const buffer = await file.arrayBuffer();
                loadedPdf = await pdfjsLib.getDocument({ data: buffer }).promise;
                tooltip.textContent = `${sizeKb} KB - ${loadedPdf.numPages} páginas`;
                await renderPageCanvas(loadedPdf);
            } catch {
                // Keep card label even if preview fails
            }
        });
    }

    async openZoomPage(pageNum, extraRotation = 0) {
        if (!this.pdfDoc || !this.hasZoomModalTarget || !this.hasZoomCanvasTarget) {
            return;
        }
        try {
            const page = await this.pdfDoc.getPage(pageNum);
            const totalRot = ((page.rotate || 0) + extraRotation) % 360;
            const viewport = page.getViewport({ scale: 1.3, rotation: totalRot });
            const canvas = this.zoomCanvasTarget;
            canvas.width = viewport.width;
            canvas.height = viewport.height;
            await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
            this.zoomModalTarget.classList.remove('is-hidden');
        } catch {
            // Ignore preview errors
        }
    }

    async openZoom(file) {
        if (!this.hasZoomModalTarget || !this.hasZoomCanvasTarget) {
            return;
        }
        try {
            const buffer = await file.arrayBuffer();
            const pdf = await pdfjsLib.getDocument({ data: buffer }).promise;
            const page = await pdf.getPage(1);
            const viewport = page.getViewport({ scale: 1.3 });
            const canvas = this.zoomCanvasTarget;
            canvas.width = viewport.width;
            canvas.height = viewport.height;
            await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
            this.zoomModalTarget.classList.remove('is-hidden');
        } catch {
            // Ignore preview errors
        }
    }

    async openZoomImage(file, rotation = 0) {
        if (!this.hasZoomModalTarget || !this.hasZoomCanvasTarget) {
            return;
        }
        try {
            const img = await this.loadImageFromFile(file);
            const canvas = this.zoomCanvasTarget;
            this.drawRotatedImage(canvas, img, rotation, 900, 720);
            this.zoomModalTarget.classList.remove('is-hidden');
        } catch {
            // Ignore preview errors
        }
    }

    closeZoom() {
        if (this.hasZoomModalTarget) {
            this.zoomModalTarget.classList.add('is-hidden');
        }
    }

    onDragOver(event) {
        event.preventDefault();
        if (this.hasDropzoneTarget) {
            this.dropzoneTarget.classList.add('is-dragover');
        }
    }

    onDragLeave() {
        if (this.hasDropzoneTarget) {
            this.dropzoneTarget.classList.remove('is-dragover');
        }
    }

    onDrop(event) {
        event.preventDefault();
        this.onDragLeave();
        const files = event.dataTransfer?.files;
        if (!files || files.length === 0) {
            return;
        }
        const cfg = TOOL_CONFIG[this.currentTool];
        if (cfg.fileMode === 'multi') {
            const input = this.formTarget.querySelector('#pdf-files');
            if (input) {
                input.files = files;
                this.onFileSelected({ target: input });
            }
        } else if (cfg.fileMode === 'single') {
            const input = this.formTarget.querySelector('#pdf-file');
            if (input) {
                const dt = new DataTransfer();
                dt.items.add(files[0]);
                input.files = dt.files;
                this.previewFile({ target: input });
            }
        }
    }

    async previewFile(event) {
        const file = event.target.files?.[0];
        this.thumbnailsTarget.innerHTML = '';
        this.formsListTarget.innerHTML = '';
        this.pageEdits.clear();
        this.pageRedactions.clear();
        this.detectedTextItems = [];
        this.modifiedTextEdits.clear();
        this.currentFile = file || null;
        this.pdfDoc = null;

        if (!file) {
            if (this.hasFileLabelTarget) {
                this.fileLabelTarget.textContent = 'o arrastra y suelta el PDF aquí';
            }
            if (this.hasPreviewAreaTarget) {
                this.previewAreaTarget.classList.add('is-hidden');
            }
            this.canvasStageTarget.classList.add('is-hidden');
            this.pageNavTarget.classList.add('is-hidden');
            return;
        }

        if (this.hasFileLabelTarget) {
            this.fileLabelTarget.textContent = `Seleccionado: ${file.name}`;
        }
        if (this.hasInitialStageTarget && this.hasActiveStageTarget) {
            this.initialStageTarget.classList.add('is-hidden');
            this.activeStageTarget.classList.remove('is-hidden');
        }

        try {
            const buffer = await file.arrayBuffer();
            const pdf = await pdfjsLib.getDocument({ data: buffer }).promise;
            this.pdfDoc = pdf;
            this.currentPage = 1;
            const order = [];

            for (let pageNum = 1; pageNum <= pdf.numPages; pageNum++) {
                const card = document.createElement('div');
                card.className = 'thumb-card';
                card.draggable = true;
                card.dataset.page = String(pageNum);

                card.addEventListener('click', () => {
                    if (this.currentTool === 'edit' || this.currentTool === 'redact' || this.currentTool === 'sign') {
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

                const previewBox = document.createElement('div');
                previewBox.className = 'thumb-preview-box';
                let rotation = 0;

                const renderThumb = async () => {
                    const page = await pdf.getPage(pageNum);
                    const totalRot = ((page.rotate || 0) + rotation) % 360;
                    const baseVp = page.getViewport({ scale: 1, rotation: totalRot });
                    const fitScale = Math.min(130 / baseVp.width, 165 / baseVp.height);
                    const viewport = page.getViewport({ scale: fitScale, rotation: totalRot });
                    let canvas = previewBox.querySelector('canvas');
                    if (!canvas) {
                        canvas = document.createElement('canvas');
                        previewBox.appendChild(canvas);
                    }
                    canvas.width = viewport.width;
                    canvas.height = viewport.height;
                    await page.render({ canvasContext: canvas.getContext('2d'), viewport }).promise;
                };

                const actions = document.createElement('div');
                actions.className = 'thumb-actions';

                const zoomBtn = document.createElement('button');
                zoomBtn.type = 'button';
                zoomBtn.className = 'thumb-action-btn';
                zoomBtn.title = 'Ampliar vista previa';
                zoomBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>';
                zoomBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    this.openZoomPage(pageNum, rotation);
                });

                const rotateBtn = document.createElement('button');
                rotateBtn.type = 'button';
                rotateBtn.className = 'thumb-action-btn';
                rotateBtn.title = 'Rotar 90°';
                rotateBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>';
                rotateBtn.addEventListener('click', async (e) => {
                    e.stopPropagation();
                    rotation = (rotation + 90) % 360;
                    await renderThumb();
                });

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'thumb-action-btn';
                removeBtn.title = 'Eliminar página';
                removeBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18M6 6l12 12"/></svg>';
                removeBtn.addEventListener('click', (e) => {
                    e.stopPropagation();
                    card.remove();
                    this.syncOrderInput();
                });

                actions.appendChild(zoomBtn);
                actions.appendChild(rotateBtn);
                actions.appendChild(removeBtn);
                card.appendChild(actions);
                card.appendChild(previewBox);

                const label = document.createElement('span');
                label.textContent = `Pág. ${pageNum}`;
                card.appendChild(label);
                this.thumbnailsTarget.appendChild(card);
                order.push(pageNum);
                await renderThumb();
            }

            if (this.hasOrderInputTarget) {
                this.orderInputTarget.value = order.join(',');
            }

            if (this.currentTool === 'edit' || this.currentTool === 'redact' || this.currentTool === 'sign') {
                if (this.hasStageMainTarget) {
                    this.stageMainTarget.classList.remove('is-hidden');
                }
                this.canvasStageTarget.classList.remove('is-hidden');
                this.pageNavTarget.classList.remove('is-hidden');
                if (this.currentTool === 'edit') {
                    await this.loadEditableTextItems();
                }
                await this.renderInteractivePage(1);
                if (this.currentTool === 'sign' && this.hasSignVisibleCheckTarget && this.signVisibleCheckTarget.checked) {
                    this.addSignatureBox();
                }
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
        const viewport = page.getViewport({ scale: this.stageScale });

        if (this.hasZoomLabelTarget) {
            this.zoomLabelTarget.textContent = `${Math.round(this.stageScale * 100)}%`;
        }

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
            : this.currentTool === 'sign'
                ? (this.signaturePlacement?.page === pageNum ? this.signaturePlacement.json : null)
                : this.pageEdits.get(pageNum)?.json;

        if (savedJson) {
            await this.fabric.loadFromJSON(savedJson);
            this.fabric.renderAll();
        } else if (this.currentTool === 'edit') {
            this.populateDetectedTextOnPage(pageNum);
        }
    }

    async loadEditableTextItems() {
        if (!this.currentFile) {
            return;
        }
        try {
            const fd = new FormData();
            fd.append('file', this.currentFile);
            const res = await fetch('/api/pdf/edit/inspect', { method: 'POST', body: fd });
            if (res.ok) {
                const payload = await res.json();
                this.detectedTextItems = payload.items || [];
            }
        } catch {
            this.detectedTextItems = [];
        }
    }

    populateDetectedTextOnPage(pageNum) {
        if (!this.fabric || !this.detectedTextItems.length) {
            return;
        }
        const cw = this.fabric.getWidth();
        const ch = this.fabric.getHeight();
        const pageItems = this.detectedTextItems.filter((it) => it.page === pageNum);

        pageItems.forEach((item, idx) => {
            const boxLeft = item.x * cw;
            const boxTop = item.y * ch;
            const boxWidth = Math.max(40, item.width * cw + 8);
            const boxHeight = Math.max(12, item.height * ch);

            const bgCover = new Rect({
                left: boxLeft - 2,
                top: boxTop - 1,
                width: boxWidth + 4,
                height: boxHeight + 2,
                fill: item.bgColor || '#ffffff',
                selectable: false,
                evented: false,
                visible: false,
                isEditBg: true,
            });

            const box = new Textbox(item.text, {
                left: boxLeft,
                top: boxTop,
                width: boxWidth,
                fontSize: Math.max(8, item.fontSize * this.stageScale),
                fontFamily: 'Helvetica, Arial, sans-serif',
                fontWeight: item.bold ? 'bold' : 'normal',
                fontStyle: item.italic ? 'italic' : 'normal',
                fill: 'rgba(0,0,0,0.01)',
                borderColor: '#2f6bff',
                hasControls: false,
                lockMovementX: true,
                lockMovementY: true,
                hoverCursor: 'text',
                pdfMeta: { ...item, uid: `${pageNum}_${idx}` },
            });

            box.on('editing:entered', () => {
                bgCover.set('visible', true);
                box.set({
                    fill: item.color || '#000000',
                });
                this.fabric.renderAll();
            });

            box.on('changed', () => {
                box.set('pdfModified', true);
            });

            box.on('editing:exited', () => {
                if (box.pdfModified || box.text !== item.text) {
                    bgCover.set('visible', true);
                    box.set({
                        pdfModified: true,
                        fill: item.color || '#000000',
                    });
                } else {
                    bgCover.set('visible', false);
                    box.set({
                        fill: 'rgba(0,0,0,0.01)',
                    });
                }
                this.fabric.renderAll();
            });

            this.fabric.add(bgCover);
            this.fabric.add(box);
        });
        this.fabric.renderAll();
    }

    saveCurrentPageState() {
        if (!this.fabric || !this.pdfDoc) {
            return;
        }
        const json = this.fabric.toJSON(['pdfMeta', 'pdfModified', 'isEditBg']);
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
            const w = this.fabric.getWidth();
            const h = this.fabric.getHeight();
            const modifiedOnPage = [];
            const extraOverlays = [];

            this.fabric.getObjects().forEach((obj) => {
                if (obj.isEditBg) {
                    return;
                }
                if (obj.pdfMeta) {
                    if (obj.pdfModified || obj.text !== obj.pdfMeta.text) {
                        modifiedOnPage.push({
                            page: this.currentPage,
                            origX: obj.pdfMeta.x,
                            origY: obj.pdfMeta.y,
                            origWidth: obj.pdfMeta.width,
                            origHeight: obj.pdfMeta.height,
                            x: Math.max(0, obj.left / w),
                            y: Math.max(0, obj.top / h),
                            text: obj.text,
                            fontSize: obj.pdfMeta.fontSize,
                            color: obj.pdfMeta.color,
                            bgColor: obj.pdfMeta.bgColor,
                            bold: obj.pdfMeta.bold,
                            italic: obj.pdfMeta.italic,
                        });
                    }
                } else {
                    extraOverlays.push(obj);
                }
            });

            if (modifiedOnPage.length > 0) {
                this.modifiedTextEdits.set(this.currentPage, modifiedOnPage);
            } else {
                this.modifiedTextEdits.delete(this.currentPage);
            }

            if (extraOverlays.length > 0) {
                const hiddenOriginal = [];
                this.fabric.getObjects().forEach((obj) => {
                    if ((obj.pdfMeta || obj.isEditBg) && obj.visible) {
                        obj.visible = false;
                        hiddenOriginal.push(obj);
                    }
                });
                const pngUrl = this.fabric.toDataURL({ format: 'png' });
                hiddenOriginal.forEach((obj) => {
                    obj.visible = true;
                });
                this.pageEdits.set(this.currentPage, { json, imageDataUrl: pngUrl });
            } else {
                if (modifiedOnPage.length > 0) {
                    this.pageEdits.set(this.currentPage, { json, imageDataUrl: null });
                } else {
                    this.pageEdits.delete(this.currentPage);
                }
            }
        } else if (this.currentTool === 'sign') {
            const objs = this.fabric.getObjects();
            if (objs.length > 0) {
                const w = this.fabric.getWidth();
                const h = this.fabric.getHeight();
                const bound = objs[0].getBoundingRect();
                this.signaturePlacement = {
                    page: this.currentPage,
                    json,
                    box: {
                        x: Math.max(0, bound.left / w),
                        y: Math.max(0, bound.top / h),
                        width: Math.min(1, bound.width / w),
                        height: Math.min(1, bound.height / h),
                    },
                };
            }
        }
    }

    onToggleVisibleSign(event) {
        if (event.target.checked && this.fabric && this.fabric.getObjects().length === 0) {
            this.addSignatureBox();
        }
    }

    addSignatureBox() {
        if (!this.fabric) {
            return;
        }
        this.fabric.clear();
        const rect = new Rect({
            left: 50,
            top: 50,
            width: 240,
            height: 82,
            fill: 'rgba(47, 107, 255, 0.14)',
            stroke: '#2f6bff',
            strokeWidth: 2,
            strokeDashArray: [6, 4],
            rx: 6,
            ry: 6,
        });
        this.fabric.add(rect);
        this.fabric.setActiveObject(rect);
        if (this.hasSignVisibleCheckTarget) {
            this.signVisibleCheckTarget.checked = true;
        }
        this.saveCurrentPageState();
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

    zoomIn() {
        if (!this.pdfDoc) {
            return;
        }
        this.saveCurrentPageState();
        this.stageScale = Math.min(2.4, +(this.stageScale + 0.2).toFixed(2));
        this.renderInteractivePage(this.currentPage);
    }

    zoomOut() {
        if (!this.pdfDoc) {
            return;
        }
        this.saveCurrentPageState();
        this.stageScale = Math.max(0.5, +(this.stageScale - 0.2).toFixed(2));
        this.renderInteractivePage(this.currentPage);
    }

    zoomReset() {
        if (!this.pdfDoc) {
            return;
        }
        this.saveCurrentPageState();
        this.stageScale = 1.0;
        this.renderInteractivePage(this.currentPage);
    }

    stepRangeUp() {
        if (!this.hasSplitRangeInputTarget) {
            return;
        }
        const current = parseInt(this.splitRangeInputTarget.value, 10);
        const max = this.pdfDoc ? this.pdfDoc.numPages : 9999;
        const next = Number.isNaN(current) ? 1 : Math.min(max, current + 1);
        this.splitRangeInputTarget.value = String(next);
    }

    stepRangeDown() {
        if (!this.hasSplitRangeInputTarget) {
            return;
        }
        const current = parseInt(this.splitRangeInputTarget.value, 10);
        const next = Number.isNaN(current) ? 1 : Math.max(1, current - 1);
        this.splitRangeInputTarget.value = String(next);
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

    async startCamera() {
        try {
            this.cameraStream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
            this.scannerVideoTarget.srcObject = this.cameraStream;
            this.scannerVideoTarget.classList.remove('is-hidden');
        } catch (err) {
            this.statusTarget.textContent = `No se pudo acceder a la cámara: ${err.message}`;
        }
    }

    captureScan() {
        const video = this.scannerVideoTarget;
        if (!video.videoWidth) {
            this.statusTarget.textContent = 'Inicia la cámara antes de capturar.';
            return;
        }
        const canvas = document.createElement('canvas');
        canvas.width = video.videoWidth;
        canvas.height = video.videoHeight;
        const ctx = canvas.getContext('2d');
        ctx.filter = 'contrast(1.25) grayscale(0.2)';
        ctx.drawImage(video, 0, 0);

        canvas.toBlob((blob) => {
            if (blob) {
                this.capturedScans.push(new File([blob], `scan_${this.capturedScans.length + 1}.jpg`, { type: 'image/jpeg' }));
                this.scanCountTarget.textContent = `Páginas capturadas: ${this.capturedScans.length}`;
                this.renderImageThumbnails(this.capturedScans);
            }
        }, 'image/jpeg', 0.9);
    }

    onImagesSelected(event) {
        const files = [...(event.target.files || [])];
        this.renderImageThumbnails(files);
    }

    onOfficeFileSelected(event) {
        const file = event.target.files?.[0] || null;
        this.thumbnailsTarget.replaceChildren();
        if (!file) {
            return;
        }

        const ext = (file.name.split('.').pop() || 'DOC').toUpperCase();
        const card = document.createElement('div');
        card.className = 'thumb-card';

        const preview = document.createElement('div');
        preview.className = 'thumb-canvas-wrap';
        const badge = document.createElement('div');
        badge.className = 'thumb-doc-badge';
        badge.textContent = ext;
        preview.appendChild(badge);

        const label = document.createElement('span');
        label.textContent = file.name;
        const sizeEl = document.createElement('span');
        sizeEl.textContent = `${(file.size / 1024).toFixed(1)} KB`;

        card.append(preview, label, sizeEl);
        this.thumbnailsTarget.appendChild(card);
    }

    onHtmlInputChanged() {
        const url = (this.formTarget.querySelector('#html-url')?.value || '').trim();
        const html = (this.formTarget.querySelector('#html-code')?.value || '').trim();
        this.thumbnailsTarget.replaceChildren();
        if (!url && !html) {
            return;
        }

        const card = document.createElement('div');
        card.className = 'thumb-card';

        const preview = document.createElement('div');
        preview.className = 'thumb-canvas-wrap';
        const badge = document.createElement('div');
        badge.className = 'thumb-doc-badge';
        badge.textContent = url ? 'URL' : 'HTML';
        preview.appendChild(badge);

        const label = document.createElement('span');
        label.textContent = url || html.slice(0, 80);

        card.append(preview, label);
        this.thumbnailsTarget.appendChild(card);
    }

    loadImageFromFile(file) {
        return new Promise((resolve, reject) => {
            const img = new Image();
            const url = URL.createObjectURL(file);
            img.onload = () => {
                URL.revokeObjectURL(url);
                resolve(img);
            };
            img.onerror = (err) => {
                URL.revokeObjectURL(url);
                reject(err);
            };
            img.src = url;
        });
    }

    drawRotatedImage(canvas, img, rotation, maxW, maxH) {
        const rad = (rotation * Math.PI) / 180;
        const swap = rotation === 90 || rotation === 270;
        const srcW = swap ? img.naturalHeight : img.naturalWidth;
        const srcH = swap ? img.naturalWidth : img.naturalHeight;
        const scale = Math.min(maxW / srcW, maxH / srcH, 1);

        canvas.width = Math.max(1, Math.round(srcW * scale));
        canvas.height = Math.max(1, Math.round(srcH * scale));

        const ctx = canvas.getContext('2d');
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        ctx.save();
        ctx.translate(canvas.width / 2, canvas.height / 2);
        ctx.rotate(rad);
        ctx.drawImage(
            img,
            (-img.naturalWidth * scale) / 2,
            (-img.naturalHeight * scale) / 2,
            img.naturalWidth * scale,
            img.naturalHeight * scale,
        );
        ctx.restore();
    }

    async exportRotatedImageFile(item) {
        if (!item.rotation) {
            return item.file;
        }
        const img = await this.loadImageFromFile(item.file);
        const canvas = document.createElement('canvas');
        this.drawRotatedImage(canvas, img, item.rotation, img.naturalWidth + img.naturalHeight, img.naturalWidth + img.naturalHeight);
        const mime = item.file.type === 'image/png' ? 'image/png' : 'image/jpeg';
        const blob = await new Promise((resolve) => canvas.toBlob(resolve, mime, 0.92));
        return blob ? new File([blob], item.file.name, { type: mime }) : item.file;
    }

    renderImageThumbnails(files) {
        if (files) {
            this.imageItems = files.map((file) => ({ file, rotation: 0 }));
        }
        const items = this.imageItems;
        this.thumbnailsTarget.replaceChildren();

        items.forEach((item, idx) => {
            const card = document.createElement('div');
            card.className = 'thumb-card';
            card.dataset.index = String(idx);

            const tooltip = document.createElement('div');
            tooltip.className = 'thumb-tooltip';
            tooltip.textContent = `${(item.file.size / 1024).toFixed(2)} KB`;
            card.appendChild(tooltip);

            const actions = document.createElement('div');
            actions.className = 'thumb-actions';

            const zoomBtn = document.createElement('button');
            zoomBtn.type = 'button';
            zoomBtn.className = 'thumb-action-btn';
            zoomBtn.title = 'Ampliar vista previa';
            zoomBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><circle cx="11" cy="11" r="7"/><path d="m21 21-4.3-4.3"/></svg>';
            zoomBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.openZoomImage(item.file, item.rotation);
            });

            const rotateBtn = document.createElement('button');
            rotateBtn.type = 'button';
            rotateBtn.className = 'thumb-action-btn';
            rotateBtn.title = 'Rotar 90°';
            rotateBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/></svg>';

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'thumb-action-btn';
            removeBtn.title = 'Quitar imagen';
            removeBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2"><path d="M18 6 6 18M6 6l12 12"/></svg>';
            removeBtn.addEventListener('click', (e) => {
                e.stopPropagation();
                this.imageItems.splice(idx, 1);
                if (this.currentTool === 'scanner') {
                    this.capturedScans = this.imageItems.map((entry) => entry.file);
                    this.scanCountTarget.textContent = `Páginas capturadas: ${this.capturedScans.length}`;
                }
                this.renderImageThumbnails();
            });

            actions.append(zoomBtn, rotateBtn, removeBtn);
            card.appendChild(actions);

            const previewBox = document.createElement('div');
            previewBox.className = 'thumb-preview-box';
            const canvas = document.createElement('canvas');
            previewBox.appendChild(canvas);

            const renderImg = async () => {
                try {
                    const img = await this.loadImageFromFile(item.file);
                    this.drawRotatedImage(canvas, img, item.rotation, 130, 165);
                } catch {
                    // Ignore broken image preview
                }
            };

            rotateBtn.addEventListener('click', async (e) => {
                e.stopPropagation();
                item.rotation = (item.rotation + 90) % 360;
                await renderImg();
            });

            const label = document.createElement('span');
            label.textContent = `${idx + 1}. ${item.file.name}`;

            card.append(previewBox, label);
            this.thumbnailsTarget.appendChild(card);
            renderImg();
        });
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

        if (this.currentTool === 'merge') {
            formData.delete('files[]');
            this.mergeFiles.forEach((f) => formData.append('files[]', f));
        } else if (this.currentTool === 'sign') {
            const pdfFile = formData.get('file');
            if (pdfFile instanceof File && pdfFile.size > 0) {
                formData.set('pdf', pdfFile);
            }
            formData.delete('file');
            if (this.signaturePlacement) {
                formData.set('page', String(this.signaturePlacement.page - 1));
                formData.set('nx', String(this.signaturePlacement.box.x));
                formData.set('ny', String(this.signaturePlacement.box.y));
                formData.set('nw', String(this.signaturePlacement.box.width));
                formData.set('nh', String(this.signaturePlacement.box.height));
            }
        } else if (this.currentTool === 'edit') {
            const overlays = [];
            this.pageEdits.forEach((val, page) => {
                if (val.imageDataUrl) {
                    overlays.push({ page, imageDataUrl: val.imageDataUrl });
                }
            });
            const allTextEdits = [];
            this.modifiedTextEdits.forEach((list) => {
                allTextEdits.push(...list);
            });
            formData.set('overlays', JSON.stringify(overlays));
            formData.set('text_edits', JSON.stringify(allTextEdits));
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
        } else if (this.currentTool === 'officeToPdf') {
            const officeFile = formData.get('office_file');
            if (officeFile instanceof File && officeFile.size > 0) {
                formData.set('file', officeFile);
            }
            formData.delete('office_file');
        } else if (this.currentTool === 'imagesToPdf') {
            formData.delete('files[]');
            const items = this.imageItems.length > 0
                ? this.imageItems
                : [...(this.formTarget.querySelector('#img-files')?.files || [])].map((file) => ({ file, rotation: 0 }));
            for (const item of items) {
                formData.append('files[]', await this.exportRotatedImageFile(item));
            }
        } else if (this.currentTool === 'scanner') {
            formData.delete('files[]');
            const items = this.imageItems.length > 0
                ? this.imageItems
                : this.capturedScans.map((file) => ({ file, rotation: 0 }));
            for (const item of items) {
                formData.append('files[]', await this.exportRotatedImageFile(item));
            }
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

            if (this.currentTool === 'compare') {
                const diff = await response.json();
                await this.renderCompareView();
                this.compareResultTarget.classList.remove('is-hidden');
                this.compareResultTarget.replaceChildren();

                const titleEl = document.createElement('strong');
                titleEl.textContent = 'Diferencias encontradas';

                const countsEl = document.createElement('p');
                countsEl.textContent = `Líneas A: ${diff.lines_a} · Líneas B: ${diff.lines_b}`;

                const removedEl = document.createElement('p');
                removedEl.textContent = `Eliminadas (${diff.removed.length}): ${diff.removed.slice(0, 5).join(' | ') || 'Ninguna'}`;

                const addedEl = document.createElement('p');
                addedEl.textContent = `Añadidas (${diff.added.length}): ${diff.added.slice(0, 5).join(' | ') || 'Ninguna'}`;

                this.compareResultTarget.append(titleEl, countsEl, removedEl, addedEl);
                this.statusTarget.textContent = 'Comparación completada.';
                return;
            }

            const blob = await response.blob();
            const disposition = response.headers.get('Content-Disposition') || '';
            const match = disposition.match(/filename="?([^"]+)"?/i);
            const filename = match ? match[1] : cfg.outputName;

            const url = URL.createObjectURL(blob);
            const kb = blob.size / 1024;
            const sizeText = kb >= 1024 ? `${(kb / 1024).toFixed(2)} MB` : `${kb.toFixed(2)} KB`;

            this.processedFiles.unshift({
                url,
                filename,
                sizeText,
                isPdf: filename.toLowerCase().endsWith('.pdf'),
            });

            if (this.hasDoneTableBodyTarget && this.hasDoneStageTarget) {
                this.renderDoneTable();
                this.initialStageTarget?.classList.add('is-hidden');
                this.activeStageTarget?.classList.add('is-hidden');
                this.doneStageTarget.classList.remove('is-hidden');
            }

            this.clearLoadedState();
            this.statusTarget.textContent = `Listo: ${filename}`;
        } catch (err) {
            this.statusTarget.textContent = `Error: ${err.message}`;
        } finally {
            this.submitBtnTarget.disabled = false;
        }
    }

    clearLoadedState() {
        this.currentFile = null;
        this.pdfDoc = null;
        this.mergeFiles = [];
        this.capturedScans = [];
        this.detectedTextItems = [];
        this.modifiedTextEdits.clear();
        this.pageEdits.clear();
        this.pageRedactions.clear();
        this.signaturePlacement = null;
        if (this.fabric) {
            this.fabric.clear();
        }
        this.thumbnailsTarget.innerHTML = '';
        this.formTarget.reset();
        if (this.hasFileLabelTarget) {
            this.fileLabelTarget.textContent = 'o arrastra y suelta el PDF aquí';
        }
    }

    renderDoneTable() {
        this.doneTableBodyTarget.replaceChildren();
        this.processedFiles.forEach((item) => {
            const tr = document.createElement('tr');

            const tdName = document.createElement('td');
            tdName.textContent = item.filename;

            const tdSize = document.createElement('td');
            tdSize.textContent = item.sizeText;

            const tdActions = document.createElement('td');
            tdActions.className = 'ilove-done-actions';

            if (item.isPdf) {
                const viewLink = document.createElement('a');
                viewLink.href = item.url;
                viewLink.target = '_blank';
                viewLink.rel = 'noopener';
                viewLink.className = 'secondary-btn ilove-view-btn';
                viewLink.textContent = 'Visualizar';
                tdActions.appendChild(viewLink);
            }

            const dlLink = document.createElement('a');
            dlLink.href = item.url;
            dlLink.download = item.filename;
            dlLink.className = 'ilove-table-dl-btn';
            dlLink.textContent = 'Descargar';
            tdActions.appendChild(dlLink);

            tr.append(tdName, tdSize, tdActions);
            this.doneTableBodyTarget.appendChild(tr);
        });
    }

    resetWorkspace() {
        if (this.hasDoneStageTarget) {
            this.doneStageTarget.classList.add('is-hidden');
        }
        this.statusTarget.textContent = '';
        this.applyTool(this.currentTool);
    }

    async onCompareFilesChanged() {
        const inputA = this.formTarget.querySelector('#compare-a');
        const inputB = this.formTarget.querySelector('#compare-b');
        const fileA = inputA?.files?.[0] || null;
        const fileB = inputB?.files?.[0] || null;

        try {
            this.compareDocA = fileA ? await pdfjsLib.getDocument({ data: await fileA.arrayBuffer() }).promise : null;
            this.compareDocB = fileB ? await pdfjsLib.getDocument({ data: await fileB.arrayBuffer() }).promise : null;

            if (this.hasCompareLabelATarget) {
                this.compareLabelATarget.textContent = fileA ? `Original (A): ${fileA.name}` : 'PDF Original (A)';
            }
            if (this.hasCompareLabelBTarget) {
                this.compareLabelBTarget.textContent = fileB ? `Modificado (B): ${fileB.name}` : 'PDF Modificado (B)';
            }

            this.comparePage = 1;
            await this.renderCompareView();
        } catch (err) {
            this.statusTarget.textContent = `No se pudo previsualizar para comparar: ${err.message}`;
        }
    }

    async prevComparePage() {
        if (this.comparePage <= 1) {
            return;
        }
        this.comparePage -= 1;
        await this.renderCompareView();
    }

    async nextComparePage() {
        const maxPages = Math.max(this.compareDocA?.numPages || 0, this.compareDocB?.numPages || 0, 1);
        if (this.comparePage >= maxPages) {
            return;
        }
        this.comparePage += 1;
        await this.renderCompareView();
    }

    async renderCompareView() {
        if (!this.hasCompareCanvasATarget || !this.hasCompareCanvasBTarget) {
            return;
        }

        const maxPages = Math.max(this.compareDocA?.numPages || 0, this.compareDocB?.numPages || 0, 1);
        if (this.comparePage > maxPages) {
            this.comparePage = maxPages;
        }

        if (this.hasComparePageIndicatorTarget) {
            this.comparePageIndicatorTarget.textContent = `${this.comparePage} / ${maxPages}`;
        }

        await this.renderSingleCompareCanvas(this.compareDocA, this.compareCanvasATarget, this.comparePage);
        await this.renderSingleCompareCanvas(this.compareDocB, this.compareCanvasBTarget, this.comparePage);

        if (this.compareDocA && this.compareDocB) {
            const diffCount = this.highlightCanvasDifferences(this.compareCanvasATarget, this.compareCanvasBTarget);
            if (this.hasCompareDiffBadgeTarget) {
                this.compareDiffBadgeTarget.textContent = diffCount > 0
                    ? `${diffCount} zonas diferentes resaltadas en amarillo`
                    : 'Sin diferencias visuales en esta página';
            }
        } else if (this.hasCompareDiffBadgeTarget) {
            this.compareDiffBadgeTarget.textContent = 'Selecciona ambos PDF para comparar';
        }
    }

    async renderSingleCompareCanvas(doc, canvas, pageNum) {
        const ctx = canvas.getContext('2d');
        if (!doc || pageNum > doc.numPages) {
            canvas.width = 420;
            canvas.height = 560;
            ctx.fillStyle = '#f8fafc';
            ctx.fillRect(0, 0, canvas.width, canvas.height);
            ctx.fillStyle = '#64748b';
            ctx.font = '14px sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(doc ? 'Sin página equivalente' : 'Sin archivo seleccionado', canvas.width / 2, canvas.height / 2);
            return;
        }

        const page = await doc.getPage(pageNum);
        const viewport = page.getViewport({ scale: 1.25 });
        canvas.width = Math.floor(viewport.width);
        canvas.height = Math.floor(viewport.height);
        await page.render({ canvasContext: ctx, viewport }).promise;
    }

    highlightCanvasDifferences(canvasA, canvasB) {
        const ctxA = canvasA.getContext('2d');
        const ctxB = canvasB.getContext('2d');
        const width = Math.min(canvasA.width, canvasB.width);
        const height = Math.min(canvasA.height, canvasB.height);
        if (width <= 0 || height <= 0) {
            return 0;
        }

        const dataA = ctxA.getImageData(0, 0, width, height).data;
        const dataB = ctxB.getImageData(0, 0, width, height).data;
        const blockSize = 10;
        let diffBlocks = 0;

        ctxA.save();
        ctxB.save();
        ctxA.fillStyle = 'rgba(250, 204, 21, 0.45)';
        ctxB.fillStyle = 'rgba(250, 204, 21, 0.45)';

        for (let by = 0; by < height; by += blockSize) {
            const bh = Math.min(blockSize, height - by);
            for (let bx = 0; bx < width; bx += blockSize) {
                const bw = Math.min(blockSize, width - bx);
                let changed = false;

                for (let y = by; y < by + bh && !changed; y += 2) {
                    for (let x = bx; x < bx + bw; x += 2) {
                        const idx = (y * width + x) * 4;
                        const delta = Math.abs(dataA[idx] - dataB[idx])
                            + Math.abs(dataA[idx + 1] - dataB[idx + 1])
                            + Math.abs(dataA[idx + 2] - dataB[idx + 2]);
                        if (delta > 45) {
                            changed = true;
                            break;
                        }
                    }
                }

                if (changed) {
                    diffBlocks += 1;
                    ctxA.fillRect(bx, by, bw, bh);
                    ctxB.fillRect(bx, by, bw, bh);
                }
            }
        }

        ctxA.restore();
        ctxB.restore();
        return diffBlocks;
    }
}
