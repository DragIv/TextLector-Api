<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AuthSessionRepository;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AuthSessionRepository::class)]
#[ORM\Table(name: 'auth_sessions')]
#[ORM\Index(name: 'auth_sessions_user', columns: ['user_id'])]
#[ORM\Index(name: 'auth_sessions_expiry', columns: ['expires_at'])]
#[ORM\UniqueConstraint(name: 'auth_sessions_refresh_token_hash_key', columns: ['refresh_token_hash'])]
class AuthSession
{
    #[ORM\Column(name: 'refresh_token_hash', length: 64, nullable: true, options: ['fixed' => true])]
    private ?string $refreshTokenHash = null;

    #[ORM\Column(name: 'revoked_at', type: Types::BIGINT, nullable: true)]
    private ?int $revokedAt = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::GUID)]
        private string $id,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(name: 'created_at', type: Types::BIGINT)]
        private int $createdAt,
        #[ORM\Column(name: 'expires_at', type: Types::BIGINT)]
        private int $expiresAt,
    ) {
    }

    public function getId(): string
    {
        return $this->id;
    }

    public function getUser(): User
    {
        return $this->user;
    }

    public function getCreatedAt(): int
    {
        return $this->createdAt;
    }

    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }

    public function getRevokedAt(): ?int
    {
        return $this->revokedAt;
    }

    public function getRefreshTokenHash(): ?string
    {
        return $this->refreshTokenHash;
    }

    public function rotateRefreshToken(string $hash, int $expiresAt): void
    {
        $this->refreshTokenHash = $hash;
        $this->expiresAt = $expiresAt;
    }

    public function revoke(int $now): void
    {
        $this->revokedAt ??= $now;
    }
}
