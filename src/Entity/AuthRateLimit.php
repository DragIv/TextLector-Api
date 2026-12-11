<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\AuthRateLimitRepository;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: AuthRateLimitRepository::class, readOnly: true)]
#[ORM\Table(name: 'auth_rate_limits')]
#[ORM\Index(name: 'auth_rate_limits_expiry', columns: ['expires_at'])]
class AuthRateLimit
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(length: 64, options: ['fixed' => true])]
        private string $bucket,
        #[ORM\Column]
        private int $hits,
        #[ORM\Column(name: 'expires_at', type: Types::BIGINT)]
        private int $expiresAt,
    ) {
    }

    public function getBucket(): string
    {
        return $this->bucket;
    }

    public function getHits(): int
    {
        return $this->hits;
    }

    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }
}
