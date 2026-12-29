<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Mime\Part\DataPart;
use Symfony\Component\Mime\Part\Multipart\FormDataPart;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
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
        ?float $nx = null,
        ?float $ny = null,
        ?float $nw = null,
        ?float $nh = null,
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

        if (null !== $nx && null !== $ny && null !== $nw && null !== $nh) {
            $fields['nx'] = (string) $nx;
            $fields['ny'] = (string) $ny;
            $fields['nw'] = (string) $nw;
            $fields['nh'] = (string) $nh;
        }

        if (null !== $tsaUrl && '' !== $tsaUrl) {
            $fields['tsa_url'] = $tsaUrl;
        }

        $formData = new FormDataPart($fields);

        try {
            $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').'/sign/pades', [
                'headers' => $formData->getPreparedHeaders()->toArray(),
                'body' => $formData->bodyToIterable(),
                'timeout' => 15,
            ]);

            if (200 !== $response->getStatusCode()) {
                throw new \RuntimeException(sprintf(
                    'Error al firmar PAdES (%d): %s',
                    $response->getStatusCode(),
                    $response->getContent(false),
                ));
            }

            return $response->getContent();
        } catch (TransportExceptionInterface $exception) {
            throw new \RuntimeException(sprintf(
                'El servicio de firma PAdES no está disponible en %s. Inicia Docker ("docker compose up -d") o el worker Python.',
                $this->workerUrl,
            ), 0, $exception);
        }
    }

    public function redact(string $pdfPath, string $redactionsJson): string
    {
        $formData = new FormDataPart([
            'pdf' => DataPart::fromPath($pdfPath, 'document.pdf', 'application/pdf'),
            'redactions' => $redactionsJson,
        ]);

        $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').'/redact', [
            'headers' => $formData->getPreparedHeaders()->toArray(),
            'body' => $formData->bodyToIterable(),
            'timeout' => 60,
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new \RuntimeException(sprintf('Python worker redact failed (%d): %s', $response->getStatusCode(), $response->getContent(false)));
        }

        return $response->getContent();
    }

    /**
     * @return array{fields: list<array{page: int, name: string, type: string, value: mixed}>}
     */
    public function inspectForms(string $pdfPath): array
    {
        $formData = new FormDataPart([
            'pdf' => DataPart::fromPath($pdfPath, 'document.pdf', 'application/pdf'),
        ]);

        $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').'/forms/inspect', [
            'headers' => $formData->getPreparedHeaders()->toArray(),
            'body' => $formData->bodyToIterable(),
            'timeout' => 30,
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new \RuntimeException(sprintf('Python worker form inspection failed (%d): %s', $response->getStatusCode(), $response->getContent(false)));
        }

        return $response->toArray();
    }

    public function fillForms(string $pdfPath, string $valuesJson, string $newFieldsJson = '[]'): string
    {
        $formData = new FormDataPart([
            'pdf' => DataPart::fromPath($pdfPath, 'document.pdf', 'application/pdf'),
            'values' => $valuesJson,
            'new_fields' => $newFieldsJson,
        ]);

        $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').'/forms/fill', [
            'headers' => $formData->getPreparedHeaders()->toArray(),
            'body' => $formData->bodyToIterable(),
            'timeout' => 60,
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new \RuntimeException(sprintf('Python worker form fill failed (%d): %s', $response->getStatusCode(), $response->getContent(false)));
        }

        return $response->getContent();
    }

    public function cropPdf(string $pdfPath, float $x, float $y, float $width, float $height, int $page = 0): string
    {
        $formData = new FormDataPart([
            'pdf' => DataPart::fromPath($pdfPath, 'document.pdf', 'application/pdf'),
            'x' => (string) $x,
            'y' => (string) $y,
            'width' => (string) $width,
            'height' => (string) $height,
            'page' => (string) $page,
        ]);

        $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').'/crop', [
            'headers' => $formData->getPreparedHeaders()->toArray(),
            'body' => $formData->bodyToIterable(),
            'timeout' => 60,
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new \RuntimeException(sprintf('Python worker crop failed (%d): %s', $response->getStatusCode(), $response->getContent(false)));
        }

        return $response->getContent();
    }

    public function pdfToOffice(string $pdfPath, string $target): string
    {
        $formData = new FormDataPart([
            'pdf' => DataPart::fromPath($pdfPath, 'document.pdf', 'application/pdf'),
            'target' => $target,
        ]);

        $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').'/convert/pdf-to-office', [
            'headers' => $formData->getPreparedHeaders()->toArray(),
            'body' => $formData->bodyToIterable(),
            'timeout' => 120,
        ]);

        if (200 !== $response->getStatusCode()) {
            throw new \RuntimeException(sprintf('Python worker conversion failed (%d): %s', $response->getStatusCode(), $response->getContent(false)));
        }

        return $response->getContent();
    }

    public function compress(string $pdfPath, string $level): string
    {
        return $this->postPdf('/compress', $pdfPath, ['level' => $level]);
    }

    public function repair(string $pdfPath): string
    {
        return $this->postPdf('/repair', $pdfPath);
    }

    public function protect(string $pdfPath, string $userPassword, string $ownerPassword, bool $allowPrint, bool $allowCopy): string
    {
        return $this->postPdf('/protect', $pdfPath, [
            'user_password' => $userPassword,
            'owner_password' => $ownerPassword,
            'allow_print' => $allowPrint ? 'true' : 'false',
            'allow_copy' => $allowCopy ? 'true' : 'false',
        ]);
    }

    public function unlock(string $pdfPath, string $password): string
    {
        return $this->postPdf('/unlock', $pdfPath, ['password' => $password]);
    }

    public function pdfToJpgZip(string $pdfPath, int $dpi): string
    {
        return $this->postPdf('/pdf-to-jpg', $pdfPath, ['dpi' => (string) $dpi]);
    }

    public function extractText(string $pdfPath): string
    {
        $formData = new FormDataPart([
            'pdf' => DataPart::fromPath($pdfPath, 'document.pdf', 'application/pdf'),
        ]);

        try {
            $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').'/extract-text', [
                'headers' => $formData->getPreparedHeaders()->toArray(),
                'body' => $formData->bodyToIterable(),
                'timeout' => 60,
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new \RuntimeException($response->getContent(false));
            }

            return (string) ($response->toArray()['text'] ?? '');
        } catch (TransportExceptionInterface $exception) {
            throw new \RuntimeException(sprintf('El servicio Python no está disponible en %s.', $this->workerUrl), 0, $exception);
        }
    }

    /**
     * @return array{items: list<array<string, mixed>>}
     */
    public function inspectEditableText(string $pdfPath): array
    {
        $formData = new FormDataPart([
            'pdf' => DataPart::fromPath($pdfPath, 'document.pdf', 'application/pdf'),
        ]);

        try {
            $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').'/edit/inspect', [
                'headers' => $formData->getPreparedHeaders()->toArray(),
                'body' => $formData->bodyToIterable(),
                'timeout' => 60,
            ]);
            if (200 !== $response->getStatusCode()) {
                throw new \RuntimeException($response->getContent(false));
            }

            return $response->toArray();
        } catch (TransportExceptionInterface $exception) {
            throw new \RuntimeException(sprintf('El servicio Python no está disponible en %s.', $this->workerUrl), 0, $exception);
        }
    }

    public function applyEdits(string $pdfPath, string $textEditsJson, string $overlaysJson): string
    {
        return $this->postPdf('/edit/apply', $pdfPath, [
            'text_edits' => $textEditsJson,
            'overlays' => $overlaysJson,
        ]);
    }

    /**
     * @param array<string, string> $extraFields
     */
    private function postPdf(string $endpoint, string $pdfPath, array $extraFields = []): string
    {
        $fields = array_merge($extraFields, [
            'pdf' => DataPart::fromPath($pdfPath, 'document.pdf', 'application/pdf'),
        ]);
        $formData = new FormDataPart($fields);

        try {
            $response = $this->httpClient->request('POST', rtrim($this->workerUrl, '/').$endpoint, [
                'headers' => $formData->getPreparedHeaders()->toArray(),
                'body' => $formData->bodyToIterable(),
                'timeout' => 90,
            ]);

            if (200 !== $response->getStatusCode()) {
                throw new \RuntimeException(sprintf('Error en worker (%d): %s', $response->getStatusCode(), $response->getContent(false)));
            }

            return $response->getContent();
        } catch (TransportExceptionInterface $exception) {
            throw new \RuntimeException(sprintf('El servicio Python no está disponible en %s. Inicia Docker o el worker Python.', $this->workerUrl), 0, $exception);
        }
    }
}
