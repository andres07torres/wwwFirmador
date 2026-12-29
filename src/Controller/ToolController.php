<?php

declare(strict_types=1);

namespace App\Controller;

use App\Service\Pdf\CliPdfProcessor;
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

    private function removeIfExists(string $path): void
    {
        if (is_file($path)) {
            @unlink($path);
        }
    }
}
