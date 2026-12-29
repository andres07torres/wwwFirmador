<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LegalControllerTest extends WebTestCase
{
    public function testPrivacyPageRendersZeroStorageNotice(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/legal/privacidad');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Política de Privacidad de DocuTodo', $crawler->filter('h1')->text());
        $this->assertStringContainsString('no almacena, archiva, indexa ni conserva ningún tipo de', $client->getResponse()->getContent());
    }

    public function testTermsPageRendersNoStorageNotice(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/legal/terminos');

        $this->assertResponseIsSuccessful();
        $this->assertStringContainsString('Términos Legales de DocuTodo', $crawler->filter('h1')->text());
        $this->assertStringContainsString('DocuTodo no almacena, conserva ni custodia dato o documento alguno en el servidor', $client->getResponse()->getContent());
    }

    public function testHomeFooterLinksToLegalPages(): void
    {
        $client = static::createClient();
        $crawler = $client->request('GET', '/');

        $this->assertResponseIsSuccessful();
        $this->assertSame(1, $crawler->filter('footer a[href="/legal/privacidad"]')->count());
        $this->assertSame(1, $crawler->filter('footer a[href="/legal/terminos"]')->count());
    }
}
