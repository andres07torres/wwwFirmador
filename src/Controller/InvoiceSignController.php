<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\SignatureAuditRepository;
use App\Service\Pdf\PdfSignerService;
use App\Service\Security\ExternalUrlValidator;
use Psr\Log\LoggerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/sign')]
final class InvoiceSignController extends AbstractController
{
    private const int MAX_PDF_BYTES = 52_428_800; // 50 MB
    private const int MAX_CERT_BYTES = 5_242_880; // 5 MB

    public function __construct(
        private readonly PdfSignerService $signerService,
        private readonly SignatureAuditRepository $auditRepository,
        private readonly ExternalUrlValidator $urlValidator,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Route('/audits', name: 'api_sign_audits', methods: ['GET'])]
    public function audits(): JsonResponse
    {
        $items = array_map(
            static fn ($audit): array => [
                'id' => $audit->getId(),
                'filename' => $audit->getOriginalFilename(),
                'hash' => $audit->getDocumentHash(),
                'ip' => $audit->getSignerIp(),
                'type' => $audit->getSignerType(),
                'status' => $audit->getStatus(),
                'created_at' => $audit->getCreatedAt()->format(\DateTimeInterface::ATOM),
            ],
            $this->auditRepository->findRecent(20),
        );

        return new JsonResponse(['audits' => $items]);
    }

    #[Route('/pades', name: 'api_sign_pades', methods: ['POST'])]
    public function signPades(Request $request): Response
    {
        $pdf = $request->files->get('pdf');
        $certificate = $request->files->get('certificate');

        if (!$pdf instanceof UploadedFile || !$certificate instanceof UploadedFile) {
            return new JsonResponse(
                ['error' => 'Se requiere el archivo PDF y el certificado (.p12 / .pfx).'],
                Response::HTTP_BAD_REQUEST,
            );
        }

        if (($pdf->getSize() ?? 0) > self::MAX_PDF_BYTES) {
            return new JsonResponse(
                ['error' => 'El archivo PDF excede el tamaño máximo permitido (50 MB).'],
                Response::HTTP_BAD_REQUEST,
            );
        }

        if (($certificate->getSize() ?? 0) > self::MAX_CERT_BYTES) {
            return new JsonResponse(
                ['error' => 'El certificado excede el tamaño máximo permitido (5 MB).'],
                Response::HTTP_BAD_REQUEST,
            );
        }

        $passphrase = (string) $request->request->get('passphrase', '');
        $reason = (string) $request->request->get('reason', 'Firma electrónica');
        $location = (string) $request->request->get('location', '');
        $tsaUrl = trim((string) $request->request->get('tsa_url', ''));
        $visible = filter_var($request->request->get('visible', false), \FILTER_VALIDATE_BOOLEAN);
        $page = max(0, (int) $request->request->get('page', 0));
        $nx = $request->request->has('nx') ? (float) $request->request->get('nx') : null;
        $ny = $request->request->has('ny') ? (float) $request->request->get('ny') : null;
        $nw = $request->request->has('nw') ? (float) $request->request->get('nw') : null;
        $nh = $request->request->has('nh') ? (float) $request->request->get('nh') : null;

        if ('' !== $tsaUrl) {
            try {
                $this->urlValidator->assertSafePublicUrl($tsaUrl);
            } catch (\InvalidArgumentException $exception) {
                return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
            }
        }

        try {
            $signedBytes = $this->signerService->signWithPkcs12(
                pdfPath: $pdf->getPathname(),
                originalFilename: $pdf->getClientOriginalName(),
                certificatePath: $certificate->getPathname(),
                passphrase: $passphrase,
                signerIp: (string) ($request->getClientIp() ?? '127.0.0.1'),
                reason: $reason,
                location: $location,
                tsaUrl: '' !== $tsaUrl ? $tsaUrl : null,
                visible: $visible,
                page: $page,
                nx: $nx,
                ny: $ny,
                nw: $nw,
                nh: $nh,
            );

            $rawBase = pathinfo($pdf->getClientOriginalName(), \PATHINFO_FILENAME) ?: 'documento';
            $baseName = preg_replace('/[^A-Za-z0-9._-]/', '_', $rawBase) ?: 'documento';

            return new Response(
                $signedBytes,
                Response::HTTP_OK,
                [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => sprintf('attachment; filename="%s_firmado.pdf"', $baseName),
                ],
            );
        } catch (\InvalidArgumentException $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_BAD_REQUEST);
        } catch (\Throwable $exception) {
            $this->logger->error('Error al firmar PDF PAdES.', ['exception' => $exception]);

            return new JsonResponse(
                ['error' => 'No se pudo firmar el documento. Verifica que el PDF, el certificado (.p12 / .pfx) y la contraseña sean válidos.'],
                Response::HTTP_UNPROCESSABLE_ENTITY,
            );
        }
    }
}
