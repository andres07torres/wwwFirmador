<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

final class ToolControllerTest extends WebTestCase
{
    public function testHomePageLoads(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('X-Frame-Options', 'SAMEORIGIN');
        self::assertNotEmpty($client->getResponse()->headers->get('Content-Security-Policy'));
        self::assertNotEmpty($client->getResponse()->headers->get('Permissions-Policy'));
        self::assertSelectorTextContains('h1', 'Todas las herramientas PDF en un solo lugar');
        self::assertSelectorCount(1, 'header.top-navbar');
        self::assertSelectorExists('.ilove-tools-grid');
        self::assertSelectorExists('footer.site-footer');
    }

    public function testNavigationPagesLoad(): void
    {
        $client = static::createClient();
        foreach (['/herramientas', '/herramientas?tool=sign'] as $uri) {
            $client->request('GET', $uri);
            self::assertResponseIsSuccessful(sprintf('Failed loading %s', $uri));
        }
    }

    public function testMergeRequiresAtLeastTwoFiles(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/pdf/merge');

        self::assertResponseStatusCodeSame(400);
    }

    public function testSignPadesRequiresPdfAndCertificate(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/sign/pades');

        self::assertResponseStatusCodeSame(400);
    }

    public function testPhase2EndpointsRequireFile(): void
    {
        $client = static::createClient();
        foreach (['/api/pdf/protect', '/api/pdf/unlock', '/api/pdf/watermark', '/api/pdf/page-numbers', '/api/pdf/edit', '/api/pdf/redact', '/api/pdf/forms/fill'] as $uri) {
            $client->request('POST', $uri);
            self::assertResponseStatusCodeSame(400, sprintf('Expected 400 for %s', $uri));
        }
    }

    public function testPhase3EndpointsRequireValidInput(): void
    {
        $client = static::createClient();
        foreach (['/api/pdf/crop', '/api/pdf/repair', '/api/pdf/pdfa', '/api/pdf/office-to-pdf', '/api/pdf/html-to-pdf', '/api/pdf/pdf-to-office', '/api/pdf/pdf-to-jpg', '/api/pdf/images-to-pdf', '/api/pdf/ocr', '/api/pdf/compare'] as $uri) {
            $client->request('POST', $uri);
            self::assertResponseStatusCodeSame(400, sprintf('Expected 400 for %s', $uri));
        }
    }

    public function testHtmlToPdfRejectsUnsafeHtml(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/pdf/html-to-pdf', ['html' => '<h1>Test</h1><script>alert(1)</script>']);
        self::assertResponseStatusCodeSame(400);

        $client->request('POST', '/api/pdf/html-to-pdf', ['html' => '<img src="file:///etc/passwd">']);
        self::assertResponseStatusCodeSame(400);
    }

    public function testPdfToOfficeRejectsInvalidTarget(): void
    {
        $client = static::createClient();
        $tmp = tempnam(sys_get_temp_dir(), 'test_pdf_');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, '%PDF-1.4 dummy');

        try {
            $uploaded = new UploadedFile($tmp, 'sample.pdf', 'application/pdf', null, true);
            $client->request('POST', '/api/pdf/pdf-to-office', ['target' => 'exe'], ['file' => $uploaded]);
            self::assertResponseStatusCodeSame(400);
        } finally {
            @unlink($tmp);
        }
    }

    public function testInvalidPdfDoesNotLeakServerPaths(): void
    {
        $client = static::createClient();
        $tmp = tempnam(sys_get_temp_dir(), 'test_bad_');
        self::assertNotFalse($tmp);
        file_put_contents($tmp, "%PDF-1.4\ncorrupted-body-without-xref");

        try {
            $uploaded = new UploadedFile($tmp, 'bad.pdf', 'application/pdf', null, true);
            $client->request('POST', '/api/pdf/compress', ['level' => 'recommended'], ['file' => $uploaded]);
            self::assertResponseStatusCodeSame(422);

            $payload = json_decode((string) $client->getResponse()->getContent(), true);
            self::assertIsArray($payload);
            self::assertArrayHasKey('error', $payload);
            self::assertDoesNotMatchRegularExpression('/([A-Za-z]:\\\\|\/tmp\/|qpdf|gs\b)/i', (string) $payload['error']);
        } finally {
            @unlink($tmp);
        }
    }
}
