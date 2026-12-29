<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Service\Security\ExternalUrlValidator;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class GotenbergClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        private ExternalUrlValidator $urlValidator,
        #[Autowire('%env(GOTENBERG_URL)%')]
        private string $gotenbergUrl,
    ) {
    }

    public function officeToPdf(string $filePath, string $originalFilename): string
    {
        $formData = new FormDataPart([
            'files' => DataPart::fromPath($filePath, $originalFilename),
        ]);

        return $this->postMultipart('/forms/libreoffice/convert', $formData);
    }

    public function htmlToPdf(string $html): string
    {
        if (strlen($html) > 2 * 1024 * 1024) {
            throw new \InvalidArgumentException('El contenido HTML excede el tamaño máximo permitido (2 MB).');
        }

        if (1 === preg_match('/(?:file:\/\/|127\.0\.0\.1|localhost|169\.254\.169\.254|<\s*script\b|<\s*iframe\b)/i', $html)) {
            throw new \InvalidArgumentException('El contenido HTML contiene etiquetas o referencias no permitidas.');
        }

        $tmpHtml = sys_get_temp_dir().'/firmador_html_'.bin2hex(random_bytes(6)).'.html';
        file_put_contents($tmpHtml, $html);

        try {
            $formData = new FormDataPart([
                'files' => DataPart::fromPath($tmpHtml, 'index.html', 'text/html'),
            ]);

            return $this->postMultipart('/forms/chromium/convert/html', $formData);
        } finally {
            @unlink($tmpHtml);
        }
    }

    public function urlToPdf(string $url): string
    {
        $this->urlValidator->assertSafePublicUrl($url);

        $formData = new FormDataPart([
            'url' => $url,
        ]);

        return $this->postMultipart('/forms/chromium/convert/url', $formData);
    }

    private function postMultipart(string $path, FormDataPart $formData): string
    {
        try {
            $response = $this->httpClient->request('POST', rtrim($this->gotenbergUrl, '/').$path, [
                'headers' => $formData->getPreparedHeaders()->toArray(),
                'body' => $formData->bodyToIterable(),
                'timeout' => 30,
            ]);

            if (200 !== $response->getStatusCode()) {
                throw new \RuntimeException(sprintf(
                    'Error en Gotenberg (%d): %s',
                    $response->getStatusCode(),
                    $response->getContent(false),
                ));
            }

            return $response->getContent();
        } catch (TransportExceptionInterface $exception) {
            throw new \RuntimeException(sprintf(
                'El servicio Gotenberg no está disponible en %s. Inicia Docker ("docker compose up -d") para conversiones Office y HTML.',
                $this->gotenbergUrl,
            ), 0, $exception);
        }
    }
}
