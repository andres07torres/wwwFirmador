<?php

declare(strict_types=1);

namespace App\Service\Pdf;

use App\Entity\SignatureAudit;
use Doctrine\ORM\EntityManagerInterface;

final readonly class PdfSignerService
{
    public function __construct(
        private PythonWorkerClient $workerClient,
        private CliPdfProcessor $cliProcessor,
        private EntityManagerInterface $entityManager,
    ) {
    }

    /**
     * Signs a PDF with PAdES via the Python worker and records an immutable audit entry.
     */
    public function signWithPkcs12(
        string $pdfPath,
        string $originalFilename,
        string $certificatePath,
        string $passphrase,
        string $signerIp,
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
        $this->cliProcessor->assertValidPdf($pdfPath);
        $documentHash = hash_file('sha256', $pdfPath);
        if (false === $documentHash) {
            throw new \RuntimeException('Unable to compute SHA-256 hash of PDF.');
        }

        try {
            $signedBytes = $this->workerClient->signPades(
                pdfPath: $pdfPath,
                certificatePath: $certificatePath,
                passphrase: $passphrase,
                reason: $reason,
                location: $location,
                tsaUrl: $tsaUrl,
                visible: $visible,
                page: $page,
                nx: $nx,
                ny: $ny,
                nw: $nw,
                nh: $nh,
            );

            $this->recordAudit($originalFilename, $documentHash, $signerIp, 'server_p12', 'signed', $reason, $location, $tsaUrl);

            return $signedBytes;
        } catch (\Throwable $exception) {
            $this->recordAudit($originalFilename, $documentHash, $signerIp, 'server_p12', 'failed', $reason, $location, $tsaUrl);

            throw $exception;
        }
    }

    private function recordAudit(
        string $originalFilename,
        string $documentHash,
        string $signerIp,
        string $signerType,
        string $status,
        ?string $reason,
        ?string $location,
        ?string $tsaUrl,
    ): void {
        try {
            $audit = new SignatureAudit(
                originalFilename: $originalFilename,
                documentHash: $documentHash,
                signerIp: $signerIp,
                signerType: $signerType,
                status: $status,
                reason: $reason,
                location: $location,
                tsaUrl: $tsaUrl,
            );
            $this->entityManager->persist($audit);
            $this->entityManager->flush();
        } catch (\Throwable) {
            // Keep signing functional if database schema has not been migrated yet.
        }
    }
}
