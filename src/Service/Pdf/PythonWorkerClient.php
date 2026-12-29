<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\HttpClientInterface;

final readonly class PythonWorkerClient
{
    public function __construct(
        private HttpClientInterface $httpClient,
        #[Autowire('%env(PYTHON_WORKER_URL)%')]
        private string $workerUrl,
    ) {
    }

    /**
     * Delegates PAdES signing to the Python pyHanko worker.
     */
    public function signPades(
        string $pdfPath,
        string $certificatePath,
        string $passphrase = '',
        string $reason = 'Firma electrónica',
        string $location = '',
        ?string $tsaUrl = null,
        bool $visible = false,
        int $page = 0,
    ): string {
        $fields = [
            'pdf' => DataPart::fromPath($pdfPath, 'document.pdf', 'application/pdf'),
            'certificate' => DataPart::fromPath($certificatePath, 'certificate.p12', 'application/x-pkcs12'),
            'passphrase' => $passphrase,
            'reason' => $reason,
            'location' => $location,
            'visible' => $visible ? 'true' : 'false',
            'page' => (string) $page,
        ];

        if (null !== $tsaUrl && '' !== $tsaUrl) {
            $fields['tsa_url'] = $tsaUrl;
        }

        $formData = new FormDataPart($fields);

        $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').'/sign/pades', [
            'headers' => $formData->getPreparedHeaders()->toArray(),
            'body' => $formData->bodyToIterable(),
            'timeout' => 60,
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new \RuntimeException(sprintf(
                'Python worker PAdES signing failed (%d): %s',
                $response->getStatusCode(),
                $response->getContent(false),
            ));
        }

        return $response->getContent();
    }
}
