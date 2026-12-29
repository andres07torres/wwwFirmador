<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\SignatureAuditRepository;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: SignatureAuditRepository::class)]
#[ORM\Table(name: 'signature_audit')]
class SignatureAudit
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 255)]
    private string $originalFilename;

    #[ORM\Column(length: 64)]
    private string $documentHash;

    #[ORM\Column(length: 45)]
    private string $signerIp;

    #[ORM\Column(length: 32)]
    private string $signerType;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $reason = null;

    #[ORM\Column(length: 255, nullable: true)]
    private ?string $location = null;

    #[ORM\Column(length: 512, nullable: true)]
    private ?string $tsaUrl = null;

    #[ORM\Column(length: 32)]
    private string $status;

    #[ORM\Column]
    private \DateTimeImmutable $createdAt;

    public function __construct(
        string $originalFilename,
        string $documentHash,
        string $signerIp,
        string $signerType,
        string $status,
        ?string $reason = null,
        ?string $location = null,
        ?string $tsaUrl = null,
    ) {
        $this->originalFilename = $originalFilename;
        $this->documentHash = $documentHash;
        $this->signerIp = $signerIp;
        $this->signerType = $signerType;
        $this->status = $status;
        $this->reason = $reason;
        $this->location = $location;
        $this->tsaUrl = $tsaUrl;
        $this->createdAt = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getOriginalFilename(): string
    {
        return $this->originalFilename;
    }

    public function getDocumentHash(): string
    {
        return $this->documentHash;
    }

    public function getSignerIp(): string
    {
        return $this->signerIp;
    }

    public function getSignerType(): string
    {
        return $this->signerType;
    }

    public function getReason(): ?string
    {
        return $this->reason;
    }

    public function getLocation(): ?string
    {
        return $this->location;
    }

    public function getTsaUrl(): ?string
    {
        return $this->tsaUrl;
    }

    public function getStatus(): string
    {
        return $this->status;
    }

    public function getCreatedAt(): \DateTimeImmutable
    {
        return $this->createdAt;
    }
}
