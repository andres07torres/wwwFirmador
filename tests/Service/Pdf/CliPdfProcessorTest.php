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
}
