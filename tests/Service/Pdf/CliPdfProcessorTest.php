<?php

declare(strict_types=1);

namespace App\Tests\Service\Pdf;

use App\Service\Pdf\CliPdfProcessor;
use PHPUnit\Framework\TestCase;

final class CliPdfProcessorTest extends TestCase
{
    public function testAssertValidPdfRejectsNonPdfFile(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'not_pdf_');
        self::assertIsString($tmpFile);
        file_put_contents($tmpFile, 'plain text');

        try {
            $processor = new CliPdfProcessor();
            $this->expectException(\InvalidArgumentException::class);
            $processor->assertValidPdf($tmpFile);
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testRotateRejectsInvalidAngle(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'pdf_');
        self::assertIsString($tmpFile);
        file_put_contents($tmpFile, "%PDF-1.4\n%%EOF\n");

        try {
            $processor = new CliPdfProcessor();
            $this->expectException(\InvalidArgumentException::class);
            $processor->rotate($tmpFile, 45, '1-z', $tmpFile.'_out.pdf');
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testCompressRejectsUnknownLevel(): void
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'pdf_');
        self::assertIsString($tmpFile);
        file_put_contents($tmpFile, "%PDF-1.4\n%%EOF\n");

        try {
            $processor = new CliPdfProcessor();
            $this->expectException(\InvalidArgumentException::class);
            $processor->compress($tmpFile, 'ultra', $tmpFile.'_out.pdf');
        } finally {
            @unlink($tmpFile);
        }
    }

    public function testMergeSplitReorderAndRotateWork(): void
    {
        $pdfA = tempnam(sys_get_temp_dir(), 'pdf_a_').'.pdf';
        $pdfB = tempnam(sys_get_temp_dir(), 'pdf_b_').'.pdf';
        $merged = tempnam(sys_get_temp_dir(), 'pdf_m_').'.pdf';
        $split = tempnam(sys_get_temp_dir(), 'pdf_s_').'.pdf';
        $reordered = tempnam(sys_get_temp_dir(), 'pdf_o_').'.pdf';
        $rotated = tempnam(sys_get_temp_dir(), 'pdf_r_').'.pdf';

        foreach ([$pdfA => 'Page A', $pdfB => 'Page B'] as $path => $text) {
            $fpdf = new \FPDF();
            $fpdf->AddPage();
            $fpdf->SetFont('Helvetica', '', 12);
            $fpdf->Text(20, 20, $text);
            $fpdf->Output('F', $path);
        }

        try {
            $processor = new CliPdfProcessor();
            $processor->merge([$pdfA, $pdfB], $merged);
            self::assertFileExists($merged);
            self::assertStringStartsWith('%PDF-', (string) file_get_contents($merged));

            $processor->splitByRange($merged, '1', $split);
            self::assertFileExists($split);

            $processor->reorder($merged, [2, 1], $reordered);
            self::assertFileExists($reordered);

            $processor->rotate($merged, 90, '1-z', $rotated);
            self::assertFileExists($rotated);
        } finally {
            foreach ([$pdfA, $pdfB, $merged, $split, $reordered, $rotated] as $tmp) {
                @unlink($tmp);
            }
        }
    }
}
