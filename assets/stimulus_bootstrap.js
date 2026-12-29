import { Application } from '@hotwired/stimulus';
import PdfWorkspaceController from './controllers/pdf_workspace_controller.js';

export const app = Application.start();
app.register('pdf-workspace', PdfWorkspaceController);
