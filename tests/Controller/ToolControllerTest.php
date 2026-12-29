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
        self::assertSelectorTextContains('h1', 'Suite PDF & Firma Electrónica');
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
}
