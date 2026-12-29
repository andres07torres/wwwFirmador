<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use setasign\Fpdi\Fpdi;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;

/**
 * Executes PDF CLI tools (qpdf, Ghostscript) using isolated argument arrays.
 */
final class CliPdfProcessor
{
    private const array COMPRESSION_PRESETS = [
        'low' => '/printer',
        'recommended' => '/ebook',
        'extreme' => '/screen',
    ];

    private const array ALLOWED_ANGLES = [90, 180, 270];

    /** @var array<string, bool> */
    private array $binaryAvailability = [];

    public function __construct(
        private readonly ?PythonWorkerClient $workerClient = null,
    ) {
    }

    public function assertValidPdf(string $path): void
    {
        if (!is_file($path)) {
            throw new \InvalidArgumentException(sprintf('PDF file not found: %s', $path));
        }

        $finfo = new \finfo(\FILEINFO_MIME_TYPE);
        $mime = $finfo->file($path);
        if ('application/pdf' !== $mime) {
            throw new \InvalidArgumentException(sprintf('Invalid MIME type "%s". Expected application/pdf.', (string) $mime));
        }
    }

    /**
     * @param non-empty-list<string> $inputPaths
     */
    public function merge(array $inputPaths, string $outputPath): void
    {
        foreach ($inputPaths as $path) {
            $this->assertValidPdf($path);
        }

        if (!$this->hasBinary('qpdf')) {
            $this->fpdiMerge($inputPaths, $outputPath);

            return;
        }

        $args = ['qpdf', '--empty', '--pages'];
        foreach ($inputPaths as $path) {
            $args[] = $path;
        }
        $args[] = '--';
        $args[] = $outputPath;

        $this->run($args);
    }

    public function splitByRange(string $inputPath, string $pageRange, string $outputPath): void
    {
        $this->assertValidPdf($inputPath);
        if (!preg_match('/^[0-9,\-z]+$/', $pageRange)) {
            throw new \InvalidArgumentException('Invalid page range format.');
        }

        if (!$this->hasBinary('qpdf')) {
            $this->fpdiSelectPages($inputPath, $pageRange, $outputPath);

            return;
        }

        $this->run(['qpdf', $inputPath, '--pages', '.', $pageRange, '--', $outputPath]);
    }

    public function splitAllPages(string $inputPath, string $outputPattern): void
    {
        $this->assertValidPdf($inputPath);

        if (!$this->hasBinary('qpdf')) {
            $this->fpdiSplitAll($inputPath, $outputPattern);

            return;
        }

        $this->run(['qpdf', '--split-pages', $inputPath, $outputPattern]);
    }

    /**
     * @param non-empty-list<int> $pageOrder 1-based page numbers
     */
    public function reorder(string $inputPath, array $pageOrder, string $outputPath): void
    {
        $this->assertValidPdf($inputPath);
        $pages = array_map(
            static function (int $page): string {
                if ($page < 1) {
                    throw new \InvalidArgumentException('Page numbers must be positive integers.');
                }

                return (string) $page;
            },
            $pageOrder,
        );

        if (!$this->hasBinary('qpdf')) {
            $this->fpdiSelectPages($inputPath, implode(',', $pages), $outputPath);

            return;
        }

        $this->run(['qpdf', $inputPath, '--pages', '.', implode(',', $pages), '--', $outputPath]);
    }

    public function rotate(string $inputPath, int $angle, string $pages, string $outputPath): void
    {
        $this->assertValidPdf($inputPath);
        if (!in_array($angle, self::ALLOWED_ANGLES, true)) {
            throw new \InvalidArgumentException('Rotation angle must be 90, 180, or 270.');
        }
        if (!preg_match('/^[0-9,\-z]+$/', $pages)) {
            throw new \InvalidArgumentException('Invalid page selection for rotation.');
        }

        if (!$this->hasBinary('qpdf')) {
            $this->fpdiRotate($inputPath, $angle, $pages, $outputPath);

            return;
        }

        $this->run([
            'qpdf',
            $inputPath,
            sprintf('--rotate=+%d:%s', $angle, $pages),
            '--',
            $outputPath,
        ]);
    }

    public function compress(string $inputPath, string $level, string $outputPath): void
    {
        $this->assertValidPdf($inputPath);
        $preset = self::COMPRESSION_PRESETS[$level] ?? null;
        if (null === $preset) {
            throw new \InvalidArgumentException('Compression level must be low, recommended, or extreme.');
        }

        if (!$this->hasBinary('gs') && null !== $this->workerClient) {
            file_put_contents($outputPath, $this->workerClient->compress($inputPath, $level));

            return;
        }

        $this->run([
            'gs',
            '-sDEVICE=pdfwrite',
            '-dCompatibilityLevel=1.4',
            '-dPDFSETTINGS='.$preset,
            '-dNOPAUSE',
            '-dQUIET',
            '-dBATCH',
            '-sOutputFile='.$outputPath,
            $inputPath,
        ]);
    }

    public function protect(
        string $inputPath,
        string $userPassword,
        string $ownerPassword,
        bool $allowPrint,
        bool $allowCopy,
        string $outputPath,
    ): void {
        $this->assertValidPdf($inputPath);
        if ('' === $userPassword && '' === $ownerPassword) {
            throw new \InvalidArgumentException('At least one password is required to protect the PDF.');
        }

        if (!$this->hasBinary('qpdf') && null !== $this->workerClient) {
            file_put_contents($outputPath, $this->workerClient->protect($inputPath, $userPassword, $ownerPassword, $allowPrint, $allowCopy));

            return;
        }

        $owner = '' !== $ownerPassword ? $ownerPassword : $userPassword;
        $this->run([
            'qpdf',
            $inputPath,
            '--encrypt',
            $userPassword,
            $owner,
            '256',
            '--print='.($allowPrint ? 'full' : 'none'),
            '--extract='.($allowCopy ? 'y' : 'n'),
            '--',
            $outputPath,
        ]);
    }

    public function unlock(string $inputPath, string $password, string $outputPath): void
    {
        $this->assertValidPdf($inputPath);

        if (!$this->hasBinary('qpdf') && null !== $this->workerClient) {
            file_put_contents($outputPath, $this->workerClient->unlock($inputPath, $password));

            return;
        }

        $args = ['qpdf'];
        if ('' !== $password) {
            $args[] = '--password='.$password;
        }
        $args[] = '--decrypt';
        $args[] = $inputPath;
        $args[] = $outputPath;

        $this->run($args);
    }

    public function repair(string $inputPath, string $outputPath): void
    {
        $this->assertValidPdf($inputPath);

        if (!$this->hasBinary('gs') && null !== $this->workerClient) {
            file_put_contents($outputPath, $this->workerClient->repair($inputPath));

            return;
        }

        $this->run([
            'gs',
            '-o',
            $outputPath,
            '-sDEVICE=pdfwrite',
            '-dPDFSETTINGS=/prepress',
            $inputPath,
        ]);
    }

    public function toPdfA(string $inputPath, string $conformance, string $outputPath): void
    {
        $this->assertValidPdf($inputPath);
        if (!$this->hasBinary('gs')) {
            throw new \RuntimeException('Ghostscript (gs) es requerido para convertir a PDF/A ISO. Inicia Docker ("docker compose up -d").');
        }
        $level = match ($conformance) {
            '1b' => '1',
            '3b' => '3',
            default => '2',
        };

        $this->run([
            'gs',
            '-dPDFA='.$level,
            '-dBATCH',
            '-dNOPAUSE',
            '-sColorConversionStrategy=RGB',
            '-sDEVICE=pdfwrite',
            '-dPDFACompatibilityPolicy=1',
            '-sOutputFile='.$outputPath,
            $inputPath,
        ]);
    }

    public function pdfToJpg(string $inputPath, string $outputPrefix, int $dpi = 150): void
    {
        $this->assertValidPdf($inputPath);
        $safeDpi = max(72, min(300, $dpi));
        $this->run(['pdftoppm', '-jpeg', '-r', (string) $safeDpi, $inputPath, $outputPrefix]);
    }

    public function ocr(string $inputPath, string $language, string $outputPath): void
    {
        $this->assertValidPdf($inputPath);
        if (!preg_match('/^[a-z]{3}(\+[a-z]{3})*$/', $language)) {
            throw new \InvalidArgumentException('Invalid OCR language code (expected e.g. spa or spa+eng).');
        }
        if (!$this->hasBinary('ocrmypdf')) {
            throw new \RuntimeException('OCRmyPDF (Tesseract) no está instalado localmente. Inicia Docker ("docker compose up -d") para ejecutar OCR.');
        }

        $this->run(['ocrmypdf', '-l', $language, '--skip-text', $inputPath, $outputPath]);
    }

    public function extractText(string $inputPath): string
    {
        $this->assertValidPdf($inputPath);

        if (!$this->hasBinary('pdftotext') && null !== $this->workerClient) {
            return $this->workerClient->extractText($inputPath);
        }

        $process = new Process(['pdftotext', $inputPath, '-']);
        $process->setTimeout(60);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }

        return $process->getOutput();
    }

    /**
     * @param list<string> $command
     */
    private function run(array $command): void
    {
        $process = new Process($command);
        $process->setTimeout(120);
        $process->run();

        if (!$process->isSuccessful()) {
            throw new ProcessFailedException($process);
        }
    }

    public function hasBinary(string $binary): bool
    {
        if (isset($this->binaryAvailability[$binary])) {
            return $this->binaryAvailability[$binary];
        }

        $finder = '\\' === \DIRECTORY_SEPARATOR ? ['where', $binary] : ['which', $binary];
        $process = new Process($finder);
        $process->setTimeout(5);
        $process->run();

        return $this->binaryAvailability[$binary] = $process->isSuccessful();
    }

    /**
     * @param non-empty-list<string> $inputPaths
     */
    private function fpdiMerge(array $inputPaths, string $outputPath): void
    {
        $pdf = $this->createFpdi();
        foreach ($inputPaths as $path) {
            $count = $pdf->setSourceFile($path);
            for ($pageNo = 1; $pageNo <= $count; ++$pageNo) {
                $tplId = $pdf->importPage($pageNo);
                $size = $pdf->getTemplateSize($tplId);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);
            }
        }
        $pdf->Output('F', $outputPath);
    }

    private function fpdiSelectPages(string $inputPath, string $pageRange, string $outputPath): void
    {
        $pdf = $this->createFpdi();
        $total = $pdf->setSourceFile($inputPath);
        $selected = $this->expandPageRange($pageRange, $total);

        foreach ($selected as $pageNo) {
            $tplId = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($tplId);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);
        }
        $pdf->Output('F', $outputPath);
    }

    private function fpdiSplitAll(string $inputPath, string $outputPattern): void
    {
        $probe = $this->createFpdi();
        $total = $probe->setSourceFile($inputPath);

        for ($pageNo = 1; $pageNo <= $total; ++$pageNo) {
            $single = $this->createFpdi();
            $single->setSourceFile($inputPath);
            $tplId = $single->importPage($pageNo);
            $size = $single->getTemplateSize($tplId);
            $single->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $single->useTemplate($tplId, 0, 0, $size['width'], $size['height']);
            $single->Output('F', str_replace('%d', (string) $pageNo, $outputPattern));
        }
    }

    private function fpdiRotate(string $inputPath, int $angle, string $pageRange, string $outputPath): void
    {
        $pdf = $this->createFpdi();
        $total = $pdf->setSourceFile($inputPath);
        $targets = $this->expandPageRange($pageRange, $total);

        for ($pageNo = 1; $pageNo <= $total; ++$pageNo) {
            $tplId = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($tplId);
            $rot = in_array($pageNo, $targets, true) ? $angle : 0;
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']], $rot);
            $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);
        }
        $pdf->Output('F', $outputPath);
    }

    private function createFpdi(): Fpdi
    {
        $pdf = new Fpdi();
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);

        return $pdf;
    }

    /**
     * @return list<int>
     */
    private function expandPageRange(string $range, int $totalPages): array
    {
        $result = [];
        foreach (explode(',', $range) as $part) {
            $part = trim(str_replace('z', (string) $totalPages, $part));
            if (preg_match('/^(\d+)-(\d+)$/', $part, $m)) {
                $start = max(1, (int) $m[1]);
                $end = min($totalPages, (int) $m[2]);
                if ($start <= $end) {
                    for ($i = $start; $i <= $end; ++$i) {
                        $result[] = $i;
                    }
                }
            } elseif (ctype_digit($part)) {
                $num = (int) $part;
                if ($num >= 1 && $num <= $totalPages) {
                    $result[] = $num;
                }
            }
        }

        if ([] === $result) {
            throw new \InvalidArgumentException('No valid pages matched the given range.');
        }

        return $result;
    }
}
