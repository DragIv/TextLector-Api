<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\EmailLoginChallengeRepository;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: EmailLoginChallengeRepository::class)]
#[ORM\Table(name: 'email_login_challenges')]
#[ORM\UniqueConstraint(name: 'email_login_challenges_email_key', columns: ['email'])]
#[ORM\Index(name: 'email_login_challenges_expiry', columns: ['expires_at'])]
class EmailLoginChallenge
{
    #[ORM\Column(options: ['default' => 0])]
    private int $attempts = 0;

    #[ORM\Column(name: 'consumed_at', type: Types::BIGINT, nullable: true)]
    private ?int $consumedAt = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::GUID)]
        private string $id,
        #[ORM\Column(length: 254)]
        private string $email,
        #[ORM\Column(name: 'code_hash', length: 64, options: ['fixed' => true])]
        private string $codeHash,
        #[ORM\Column(name: 'expires_at', type: Types::BIGINT)]
        private int $expiresAt,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getEmail(): string
    {
        return $this->email;
    }

    public function getCodeHash(): string
    {
        return $this->codeHash;
    }

    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    public function getConsumedAt(): ?int
    {
        return $this->consumedAt;
    }

    public function recordAttempt(): void
    {
        ++$this->attempts;
    }

    public function consume(int $now): void
    {
        $this->consumedAt = $now;
    }
}
