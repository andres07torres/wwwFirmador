<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class GotenbergClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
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
        if (!filter_var($url, \FILTER_VALIDATE_URL)) {
            throw new \InvalidArgumentException('URL inválida para convertir a PDF.');
        }

        $formData = new FormDataPart([
            'url' => $url,
        ]);

        return $this->postMultipart('/forms/chromium/convert/url', $formData);
    }

    private function postMultipart(string $path, FormDataPart $formData): string
    {
        $response = $this->httpClient->request('POST', rtrim($this->gotenbergUrl, '/').$path, [
            'headers' => $formData->getPreparedHeaders()->toArray(),
            'body' => $formData->bodyToIterable(),
            'timeout' => 120,
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new \RuntimeException(sprintf(
                'Gotenberg conversion failed (%d): %s',
                $response->getStatusCode(),
                $response->getContent(false),
            ));
        }

        return $response->getContent();
    }
}
