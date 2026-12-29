<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class ToolControllerTest extends WebTestCase
{
    public function testHomePageLoads(): void
    {
        $client = static::createClient();
        $client->request('GET', '/');

        self::assertResponseIsSuccessful();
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
}
