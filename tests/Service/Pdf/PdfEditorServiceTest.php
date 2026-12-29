<?php

declare(strict_types=1);

namespace App\Tests\Service\Pdf;

use App\Service\Pdf\CliPdfProcessor;
use App\Service\Pdf\PdfEditorService;
use PHPUnit\Framework\TestCase;

final class PdfEditorServiceTest extends TestCase
{
    public function testAddWatermarkAndPageNumbersProduceValidPdf(): void
    {
        $fpdf = new \FPDF();
        $fpdf->AddPage();
        $fpdf->SetFont('Helvetica', '', 12);
        $fpdf->Text(20, 20, 'Documento de prueba');
        $rawPdf = (string) $fpdf->Output('S');

        $tmpFile = tempnam(sys_get_temp_dir(), 'fpdi_test_');
        self::assertIsString($tmpFile);
        file_put_contents($tmpFile, $rawPdf);

        try {
            $editor = new PdfEditorService(new CliPdfProcessor());

            $watermarked = $editor->addWatermark($tmpFile, 'BORRADOR');
            self::assertStringStartsWith('%PDF-', $watermarked);

            $numbered = $editor->addPageNumbers($tmpFile);
            self::assertStringStartsWith('%PDF-', $numbered);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testImagesToPdfCreatesValidPdf(): void
    {
        $pngBase64 = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNk+A8AAQUBAScY42YAAAAASUVORK5CYII=';
        $imgPath = tempnam(sys_get_temp_dir(), 'img_test_').'.png';
        file_put_contents($imgPath, base64_decode($pngBase64));

        try {
            $editor = new PdfEditorService(new CliPdfProcessor());
            $pdfBytes = $editor->imagesToPdf([$imgPath]);
            self::assertStringStartsWith('%PDF-', $pdfBytes);
        } finally {
            @unlink($imgPath);
        }
    }
}
