<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use setasign\Fpdi\Fpdi;

/**
 * Stamps watermarks, page numbers, and visual Fabric.js overlays onto existing PDFs via FPDI + FPDF.
 */
final readonly class PdfEditorService
{
    public function __construct(
        private CliPdfProcessor $cliProcessor,
    ) {
    }

    public function addWatermark(
        string $inputPath,
        string $text,
        float $opacity = 0.25,
        float $angle = 45.0,
        string $position = 'center',
        int $fontSize = 36,
        string $colorHex = '#b91c1c',
        string $pageRange = 'all',
        ?string $imagePath = null,
    ): string {
        $this->cliProcessor->assertValidPdf($inputPath);

        $pdf = $this->createFpdi();
        $pageCount = $pdf->setSourceFile($inputPath);
        $targetPages = $this->parsePageSelection($pageRange, $pageCount);
        [$r, $g, $b] = $this->hexToRgb($colorHex);

        for ($pageNo = 1; $pageNo <= $pageCount; ++$pageNo) {
            $tplId = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($tplId);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);

            if (!in_array($pageNo, $targetPages, true)) {
                continue;
            }

            $cx = $size['width'] / 2;
            $cy = $size['height'] / 2;

            [$x, $y] = match ($position) {
                'top-left' => [20.0, 20.0],
                'top-right' => [$size['width'] - 60.0, 20.0],
                'bottom-left' => [20.0, $size['height'] - 25.0],
                'bottom-right' => [$size['width'] - 60.0, $size['height'] - 25.0],
                default => [$cx, $cy],
            };

            if (null !== $imagePath && is_file($imagePath)) {
                $finfo = new \finfo(\FILEINFO_MIME_TYPE);
                $mime = $finfo->file($imagePath);
                if (!in_array($mime, ['image/jpeg', 'image/png'], true)) {
                    throw new \InvalidArgumentException('El logo de marca de agua debe ser una imagen JPG o PNG válida.');
                }

                $imgW = min(80.0, $size['width'] * 0.4);
                $pdf->Image($imagePath, $x - ($imgW / 2), $y - ($imgW / 2), $imgW, 0);
            } elseif ('' !== trim($text)) {
                $pdf->SetFont('Helvetica', 'B', max(8, min(120, $fontSize)));
                $pdf->SetTextColor(
                    $this->blendWithWhite($r, $opacity),
                    $this->blendWithWhite($g, $opacity),
                    $this->blendWithWhite($b, $opacity),
                );
                $encoded = $this->toLatin1($text);
                $textWidth = $pdf->GetStringWidth($encoded);
                $drawX = 'center' === $position ? $x - ($textWidth / 2) : $x;
                $pdf->rotatedText($drawX, $y, $encoded, $angle, $x, $y);
            }
        }

        return (string) $pdf->Output('S');
    }

    public function addPageNumbers(
        string $inputPath,
        string $format = 'Página {n} de {total}',
        string $position = 'bottom-center',
        int $startPage = 1,
        int $startNumber = 1,
        int $fontSize = 10,
    ): string {
        $this->cliProcessor->assertValidPdf($inputPath);

        $pdf = $this->createFpdi();
        $pageCount = $pdf->setSourceFile($inputPath);

        for ($pageNo = 1; $pageNo <= $pageCount; ++$pageNo) {
            $tplId = $pdf->importPage($pageNo);
            $size = $pdf->getTemplateSize($tplId);
            $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
            $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);

            if ($pageNo < $startPage) {
                continue;
            }

            $displayNumber = $startNumber + ($pageNo - $startPage);
            $label = $this->toLatin1(str_replace(
                ['{n}', '{total}'],
                [(string) $displayNumber, (string) $pageCount],
                $format,
            ));

            $pdf->SetFont('Helvetica', '', max(6, min(36, $fontSize)));
            $pdf->SetTextColor(60, 60, 60);
            $textWidth = $pdf->GetStringWidth($label);

            $y = str_starts_with($position, 'top-') ? 10.0 : max(10.0, $size['height'] - 12.0);
            $x = match (true) {
                str_ends_with($position, '-left') => 15.0,
                str_ends_with($position, '-right') => max(15.0, $size['width'] - $textWidth - 15.0),
                default => max(10.0, ($size['width'] - $textWidth) / 2),
            };

            $pdf->Text($x, $y, $label);
        }

        return (string) $pdf->Output('S');
    }

    /**
     * @param list<array{page: int, imageDataUrl: string}> $overlays
     */
    public function applyVisualEdits(string $inputPath, array $overlays): string
    {
        $this->cliProcessor->assertValidPdf($inputPath);

        $byPage = [];
        foreach ($overlays as $overlay) {
            $page = (int) ($overlay['page'] ?? 0);
            $dataUrl = (string) ($overlay['imageDataUrl'] ?? '');
            if ($page > 0 && str_starts_with($dataUrl, 'data:image/png;base64,')) {
                $byPage[$page] = $dataUrl;
            }
        }

        $pdf = $this->createFpdi();
        $pageCount = $pdf->setSourceFile($inputPath);
        $tempImages = [];

        try {
            for ($pageNo = 1; $pageNo <= $pageCount; ++$pageNo) {
                $tplId = $pdf->importPage($pageNo);
                $size = $pdf->getTemplateSize($tplId);
                $pdf->AddPage($size['orientation'], [$size['width'], $size['height']]);
                $pdf->useTemplate($tplId, 0, 0, $size['width'], $size['height']);

                if (!isset($byPage[$pageNo])) {
                    continue;
                }

                $raw = base64_decode(substr($byPage[$pageNo], strlen('data:image/png;base64,')), true);
                if (false === $raw) {
                    continue;
                }

                $imgPath = sys_get_temp_dir().'/firmador_overlay_'.bin2hex(random_bytes(6)).'.png';
                file_put_contents($imgPath, $raw);
                $tempImages[] = $imgPath;

                $pdf->Image($imgPath, 0, 0, $size['width'], $size['height'], 'PNG');
            }

            return (string) $pdf->Output('S');
        } finally {
            foreach ($tempImages as $tmp) {
                @unlink($tmp);
            }
        }
    }

    /**
     * @param non-empty-list<string> $imagePaths
     */
    public function imagesToPdf(array $imagePaths): string
    {
        $pdf = new \FPDF();
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);

        foreach ($imagePaths as $path) {
            if (!is_file($path)) {
                throw new \InvalidArgumentException(sprintf('Image file not found: %s', $path));
            }
            $info = @getimagesize($path);
            if (false === $info) {
                throw new \InvalidArgumentException('Invalid image file.');
            }
            [$imgW, $imgH] = $info;
            $orientation = $imgW > $imgH ? 'L' : 'P';
            $pdf->AddPage($orientation, 'A4');
            $pageW = $pdf->GetPageWidth();
            $pageH = $pdf->GetPageHeight();
            $margin = 10.0;
            $maxW = $pageW - ($margin * 2);
            $maxH = $pageH - ($margin * 2);
            $ratio = min($maxW / $imgW, $maxH / $imgH);
            $drawW = $imgW * $ratio;
            $drawH = $imgH * $ratio;
            $x = ($pageW - $drawW) / 2;
            $y = ($pageH - $drawH) / 2;

            $type = \IMAGETYPE_PNG === $info[2] ? 'PNG' : 'JPG';
            $pdf->Image($path, $x, $y, $drawW, $drawH, $type);
        }

        return (string) $pdf->Output('S');
    }

    private function createFpdi(): object
    {
        $pdf = new class extends Fpdi {
            public function rotatedText(float $x, float $y, string $text, float $angle, float $cx, float $cy): void
            {
                if (0.0 === $angle) {
                    $this->Text($x, $y, $text);

                    return;
                }

                $rad = deg2rad($angle);
                $c = cos($rad);
                $s = sin($rad);
                $px = $cx * $this->k;
                $py = ($this->h - $cy) * $this->k;

                $this->_out(sprintf(
                    'q %.5F %.5F %.5F %.5F %.2F %.2F cm 1 0 0 1 %.2F %.2F cm',
                    $c,
                    $s,
                    -$s,
                    $c,
                    $px,
                    $py,
                    -$px,
                    -$py,
                ));
                $this->Text($x, $y, $text);
                $this->_out('Q');
            }
        };
        $pdf->SetAutoPageBreak(false);
        $pdf->SetMargins(0, 0, 0);

        return $pdf;
    }

    private function toLatin1(string $text): string
    {
        $converted = iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $text);

        return false !== $converted ? $converted : $text;
    }

    private function blendWithWhite(int $channel, float $opacity): int
    {
        $alpha = max(0.05, min(1.0, $opacity));

        return (int) round(255 - (255 - $channel) * $alpha);
    }

    /**
     * @return list<int>
     */
    private function parsePageSelection(string $pageRange, int $totalPages): array
    {
        $trimmed = trim($pageRange);
        if ('' === $trimmed || 'all' === strtolower($trimmed)) {
            return range(1, max(1, $totalPages));
        }

        $pages = [];
        foreach (explode(',', $trimmed) as $part) {
            $part = trim($part);
            if (preg_match('/^(\d+)-(\d+)$/', $part, $m)) {
                $start = max(1, (int) $m[1]);
                $end = min($totalPages, (int) $m[2]);
                for ($i = $start; $i <= $end; ++$i) {
                    $pages[$i] = $i;
                }
            } elseif (ctype_digit($part)) {
                $num = (int) $part;
                if ($num >= 1 && $num <= $totalPages) {
                    $pages[$num] = $num;
                }
            }
        }

        return array_values($pages);
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function hexToRgb(string $hex): array
    {
        $clean = ltrim(trim($hex), '#');
        if (6 !== strlen($clean) || !ctype_xdigit($clean)) {
            return [185, 28, 28];
        }

        return [
            (int) hexdec(substr($clean, 0, 2)),
            (int) hexdec(substr($clean, 2, 2)),
            (int) hexdec(substr($clean, 4, 2)),
        ];
    }
}
