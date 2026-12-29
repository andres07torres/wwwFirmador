<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Pdf\CliPdfProcessor;
use App\Service\Pdf\GotenbergClient;
use App\Service\Pdf\PdfEditorService;
use App\Service\Pdf\PythonWorkerClient;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/pdf')]
final class ToolController extends AbstractController
{
    public function __construct(
        private readonly CliPdfProcessor $cliProcessor,
        private readonly PdfEditorService $editorService,
        private readonly PythonWorkerClient $workerClient,
        private readonly GotenbergClient $gotenbergClient,
    ) {
    }

    #[Route('/merge', name: 'api_pdf_merge', methods: ['POST'])]
    public function merge(Request $request): Response
    {
        /** @var list<UploadedFile> $files */
        $files = $request->files->all('files');
        if (count($files) < 2) {
            return new JsonResponse(['error' => 'Se requieren al menos 2 archivos PDF para unir.'], Response::HTTP_BAD_REQUEST);
        }

        $inputPaths = [];
        foreach ($files as $file) {
            if (!$file instanceof UploadedFile) {
                continue;
            }
            $inputPaths[] = $file->getPathname();
        }

        if (count($inputPaths) < 2) {
            return new JsonResponse(['error' => 'Se requieren al menos 2 archivos PDF válidos.'], Response::HTTP_BAD_REQUEST);
        }

        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->merge($inputPaths, $outputPath);

            return $this->downloadAndDelete($outputPath, 'unido.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/split', name: 'api_pdf_split', methods: ['POST'])]
    public function split(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $mode = (string) $request->request->get('mode', 'range');
        if ('pages' === $mode) {
            return $this->splitIntoZip($file);
        }

        $range = trim((string) $request->request->get('range', '1'));
        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->splitByRange($file->getPathname(), $range, $outputPath);

            return $this->downloadAndDelete($outputPath, 'dividido.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/reorder', name: 'api_pdf_reorder', methods: ['POST'])]
    public function reorder(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $rawOrder = (string) $request->request->get('order', '');
        $parts = array_values(array_filter(array_map('trim', explode(',', $rawOrder)), static fn (string $v): bool => '' !== $v));
        $pageOrder = array_map('intval', $parts);

        if ([] === $pageOrder) {
            return new JsonResponse(['error' => 'Debes indicar el orden de páginas (ej. 3,1,2).'], Response::HTTP_BAD_REQUEST);
        }

        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->reorder($file->getPathname(), $pageOrder, $outputPath);

            return $this->downloadAndDelete($outputPath, 'ordenado.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/rotate', name: 'api_pdf_rotate', methods: ['POST'])]
    public function rotate(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $angle = (int) $request->request->get('angle', 90);
        $pages = trim((string) $request->request->get('pages', '1-z'));
        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->rotate($file->getPathname(), $angle, $pages, $outputPath);

            return $this->downloadAndDelete($outputPath, 'rotado.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/compress', name: 'api_pdf_compress', methods: ['POST'])]
    public function compress(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $level = (string) $request->request->get('level', 'recommended');
        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->compress($file->getPathname(), $level, $outputPath);

            return $this->downloadAndDelete($outputPath, 'comprimido.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/protect', name: 'api_pdf_protect', methods: ['POST'])]
    public function protect(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $userPassword = (string) $request->request->get('user_password', '');
        $ownerPassword = (string) $request->request->get('owner_password', '');
        $allowPrint = filter_var($request->request->get('allow_print', true), \FILTER_VALIDATE_BOOLEAN);
        $allowCopy = filter_var($request->request->get('allow_copy', false), \FILTER_VALIDATE_BOOLEAN);
        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->protect($file->getPathname(), $userPassword, $ownerPassword, $allowPrint, $allowCopy, $outputPath);

            return $this->downloadAndDelete($outputPath, 'protegido.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/unlock', name: 'api_pdf_unlock', methods: ['POST'])]
    public function unlock(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $password = (string) $request->request->get('password', '');
        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->unlock($file->getPathname(), $password, $outputPath);

            return $this->downloadAndDelete($outputPath, 'desbloqueado.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/watermark', name: 'api_pdf_watermark', methods: ['POST'])]
    public function watermark(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $logo = $request->files->get('logo');
        $text = (string) $request->request->get('text', 'CONFIDENCIAL');
        $opacity = (float) $request->request->get('opacity', 0.25);
        $angle = (float) $request->request->get('angle', 45);
        $position = (string) $request->request->get('position', 'center');
        $fontSize = (int) $request->request->get('font_size', 36);
        $color = (string) $request->request->get('color', '#b91c1c');
        $pages = (string) $request->request->get('pages', 'all');

        try {
            $bytes = $this->editorService->addWatermark(
                inputPath: $file->getPathname(),
                text: $text,
                opacity: $opacity,
                angle: $angle,
                position: $position,
                fontSize: $fontSize,
                colorHex: $color,
                pageRange: $pages,
                imagePath: $logo instanceof UploadedFile ? $logo->getPathname() : null,
            );

            return $this->pdfBytesResponse($bytes, 'marca_agua.pdf');
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/page-numbers', name: 'api_pdf_page_numbers', methods: ['POST'])]
    public function pageNumbers(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $format = (string) $request->request->get('format', 'Página {n} de {total}');
        $position = (string) $request->request->get('position', 'bottom-center');
        $startPage = max(1, (int) $request->request->get('start_page', 1));
        $startNumber = max(1, (int) $request->request->get('start_number', 1));
        $fontSize = max(6, (int) $request->request->get('font_size', 10));

        try {
            $bytes = $this->editorService->addPageNumbers(
                inputPath: $file->getPathname(),
                format: $format,
                position: $position,
                startPage: $startPage,
                startNumber: $startNumber,
                fontSize: $fontSize,
            );

            return $this->pdfBytesResponse($bytes, 'numerado.pdf');
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/edit', name: 'api_pdf_edit', methods: ['POST'])]
    public function edit(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $overlays = json_decode((string) $request->request->get('overlays', '[]'), true);
        if (!is_array($overlays)) {
            return new JsonResponse(['error' => 'Formato de ediciones inválido.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $bytes = $this->editorService->applyVisualEdits($file->getPathname(), $overlays);

            return $this->pdfBytesResponse($bytes, 'editado.pdf');
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/redact', name: 'api_pdf_redact', methods: ['POST'])]
    public function redact(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $redactions = (string) $request->request->get('redactions', '[]');

        try {
            $this->cliProcessor->assertValidPdf($file->getPathname());
            $bytes = $this->workerClient->redact($file->getPathname(), $redactions);

            return $this->pdfBytesResponse($bytes, 'censurado.pdf');
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/forms/inspect', name: 'api_pdf_forms_inspect', methods: ['POST'])]
    public function inspectForms(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $this->cliProcessor->assertValidPdf($file->getPathname());

            return new JsonResponse($this->workerClient->inspectForms($file->getPathname()));
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/forms/fill', name: 'api_pdf_forms_fill', methods: ['POST'])]
    public function fillForms(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $values = (string) $request->request->get('values', '{}');
        $newFields = (string) $request->request->get('new_fields', '[]');

        try {
            $this->cliProcessor->assertValidPdf($file->getPathname());
            $bytes = $this->workerClient->fillForms($file->getPathname(), $values, $newFields);

            return $this->pdfBytesResponse($bytes, 'formulario.pdf');
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/crop', name: 'api_pdf_crop', methods: ['POST'])]
    public function crop(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $x = (float) $request->request->get('x', 0.0);
        $y = (float) $request->request->get('y', 0.0);
        $width = (float) $request->request->get('width', 1.0);
        $height = (float) $request->request->get('height', 1.0);
        $page = (int) $request->request->get('page', 0);

        try {
            $this->cliProcessor->assertValidPdf($file->getPathname());
            $bytes = $this->workerClient->cropPdf($file->getPathname(), $x, $y, $width, $height, $page);

            return $this->pdfBytesResponse($bytes, 'recortado.pdf');
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/repair', name: 'api_pdf_repair', methods: ['POST'])]
    public function repair(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->repair($file->getPathname(), $outputPath);

            return $this->downloadAndDelete($outputPath, 'reparado.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/pdfa', name: 'api_pdf_pdfa', methods: ['POST'])]
    public function toPdfA(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $conformance = (string) $request->request->get('conformance', '2b');
        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->toPdfA($file->getPathname(), $conformance, $outputPath);

            return $this->downloadAndDelete($outputPath, 'archivo_pdfa.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/office-to-pdf', name: 'api_pdf_office_to_pdf', methods: ['POST'])]
    public function officeToPdf(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo Word, Excel o PowerPoint.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $bytes = $this->gotenbergClient->officeToPdf($file->getPathname(), $file->getClientOriginalName());

            return $this->pdfBytesResponse($bytes, 'convertido.pdf');
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/html-to-pdf', name: 'api_pdf_html_to_pdf', methods: ['POST'])]
    public function htmlToPdf(Request $request): Response
    {
        $url = trim((string) $request->request->get('url', ''));
        $html = (string) $request->request->get('html', '');

        if ('' === $url && '' === trim($html)) {
            return new JsonResponse(['error' => 'Proporciona una URL o código HTML.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $bytes = '' !== $url
                ? $this->gotenbergClient->urlToPdf($url)
                : $this->gotenbergClient->htmlToPdf($html);

            return $this->pdfBytesResponse($bytes, 'web.pdf');
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/pdf-to-office', name: 'api_pdf_to_office', methods: ['POST'])]
    public function pdfToOffice(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $target = strtolower((string) $request->request->get('target', 'docx'));
        $mime = match ($target) {
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            default => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        };

        try {
            $this->cliProcessor->assertValidPdf($file->getPathname());
            $bytes = $this->workerClient->pdfToOffice($file->getPathname(), $target);

            return new Response(
                $bytes,
                Response::HTTP_OK,
                [
                    'Content-Type' => $mime,
                    'Content-Disposition' => sprintf('attachment; filename="convertido.%s"', $target),
                ],
            );
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/pdf-to-jpg', name: 'api_pdf_to_jpg', methods: ['POST'])]
    public function pdfToJpg(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $dpi = (int) $request->request->get('dpi', 150);
        $workDir = sys_get_temp_dir().'/pdf_jpg_'.bin2hex(random_bytes(6));
        mkdir($workDir, 0775, true);
        $zipPath = $this->createTempPath('.zip');

        try {
            $this->cliProcessor->pdfToJpg($file->getPathname(), $workDir.'/page', $dpi);

            $zip = new \ZipArchive();
            if (true !== $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
                throw new \RuntimeException('No se pudo crear el archivo ZIP.');
            }

            $images = glob($workDir.'/page-*.jpg') ?: [];
            sort($images, \SORT_NATURAL);
            foreach ($images as $img) {
                $zip->addFile($img, basename($img));
            }
            $zip->close();

            return $this->downloadAndDelete($zipPath, 'paginas_jpg.zip');
        } catch (\Throwable $exception) {
            $this->removeIfExists($zipPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } finally {
            foreach (glob($workDir.'/*') ?: [] as $tmp) {
                @unlink($tmp);
            }
            @rmdir($workDir);
        }
    }

    #[Route('/images-to-pdf', name: 'api_pdf_images_to_pdf', methods: ['POST'])]
    public function imagesToPdf(Request $request): Response
    {
        /** @var list<UploadedFile> $files */
        $files = $request->files->all('files');
        $paths = [];
        foreach ($files as $file) {
            if ($file instanceof UploadedFile) {
                $paths[] = $file->getPathname();
            }
        }

        if ([] === $paths) {
            return new JsonResponse(['error' => 'Debes subir al menos una imagen JPG o PNG.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $bytes = $this->editorService->imagesToPdf($paths);

            return $this->pdfBytesResponse($bytes, 'imagenes.pdf');
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/ocr', name: 'api_pdf_ocr', methods: ['POST'])]
    public function ocr(Request $request): Response
    {
        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Debes subir un archivo PDF.'], Response::HTTP_BAD_REQUEST);
        }

        $language = (string) $request->request->get('language', 'spa+eng');
        $outputPath = $this->createTempPath('.pdf');

        try {
            $this->cliProcessor->ocr($file->getPathname(), $language, $outputPath);

            return $this->downloadAndDelete($outputPath, 'ocr_buscable.pdf');
        } catch (\Throwable $exception) {
            $this->removeIfExists($outputPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    #[Route('/compare', name: 'api_pdf_compare', methods: ['POST'])]
    public function compare(Request $request): Response
    {
        $fileA = $request->files->get('file_a');
        $fileB = $request->files->get('file_b');
        if (!$fileA instanceof UploadedFile || !$fileB instanceof UploadedFile) {
            return new JsonResponse(['error' => 'Se requieren dos archivos PDF para comparar.'], Response::HTTP_BAD_REQUEST);
        }

        try {
            $textA = preg_split('/\R/', $this->cliProcessor->extractText($fileA->getPathname())) ?: [];
            $textB = preg_split('/\R/', $this->cliProcessor->extractText($fileB->getPathname())) ?: [];

            $removed = array_values(array_diff($textA, $textB));
            $added = array_values(array_diff($textB, $textA));

            return new JsonResponse([
                'lines_a' => count($textA),
                'lines_b' => count($textB),
                'removed' => array_slice(array_values(array_filter($removed, static fn (string $l): bool => '' !== trim($l))), 0, 50),
                'added' => array_slice(array_values(array_filter($added, static fn (string $l): bool => '' !== trim($l))), 0, 50),
            ]);
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }

    private function splitIntoZip(UploadedFile $file): Response
    {
        $workDir = sys_get_temp_dir().'/pdf_split_'.bin2hex(random_bytes(6));
        mkdir($workDir, 0775, true);
        $zipPath = $this->createTempPath('.zip');

        try {
            $this->cliProcessor->splitAllPages($file->getPathname(), $workDir.'/page-%d.pdf');

            $zip = new \ZipArchive();
            if (true !== $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE)) {
                throw new \RuntimeException('No se pudo crear el archivo ZIP.');
            }

            $pages = glob($workDir.'/page-*.pdf') ?: [];
            sort($pages, \SORT_NATURAL);
            foreach ($pages as $pageFile) {
                $zip->addFile($pageFile, basename($pageFile));
            }
            $zip->close();

            return $this->downloadAndDelete($zipPath, 'paginas.zip');
        } catch (\Throwable $exception) {
            $this->removeIfExists($zipPath);

            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        } finally {
            foreach (glob($workDir.'/*') ?: [] as $tmp) {
                @unlink($tmp);
            }
            @rmdir($workDir);
        }
    }

    private function createTempPath(string $suffix): string
    {
        return sys_get_temp_dir().'/firmador_'.bin2hex(random_bytes(8)).$suffix;
    }

    private function downloadAndDelete(string $path, string $downloadName): BinaryFileResponse
    {
        $response = new BinaryFileResponse($path);
        $response->setContentDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $downloadName);
        $response->deleteFileAfterSend(true);

        return $response;
    }

    private function pdfBytesResponse(string $bytes, string $downloadName): Response
    {
        return new Response(
            $bytes,
            Response::HTTP_OK,
            [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => sprintf('attachment; filename="%s"', $downloadName),
            ],
        );
    }

    private function removeIfExists(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
