<?php

declare(strict_types=1);

namespace App\Controller;

use App\Repository\SignatureAuditRepository;
use App\Service\Pdf\PdfSignerService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

#[Route('/api/sign')]
final class InvoiceSignController extends AbstractController
{
    public function __construct(
        private readonly PdfSignerService $signerService,
        private readonly SignatureAuditRepository $auditRepository,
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

        $passphrase = (string) $request->request->get('passphrase', '');
        $reason = (string) $request->request->get('reason', 'Firma electrónica');
        $location = (string) $request->request->get('location', '');
        $tsaUrl = trim((string) $request->request->get('tsa_url', ''));
        $visible = filter_var($request->request->get('visible', false), \FILTER_VALIDATE_BOOLEAN);
        $page = max(0, (int) $request->request->get('page', 0));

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
            );

            $baseName = pathinfo($pdf->getClientOriginalName(), \PATHINFO_FILENAME) ?: 'documento';

            return new Response(
                $signedBytes,
                Response::HTTP_OK,
                [
                    'Content-Type' => 'application/pdf',
                    'Content-Disposition' => sprintf('attachment; filename="%s_firmado.pdf"', $baseName),
                ],
            );
        } catch (\Throwable $exception) {
            return new JsonResponse(['error' => $exception->getMessage()], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
    }
}
