<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'sync_subscriptions')]
class SyncSubscription
{
    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Column(name: 'starts_at', type: Types::BIGINT)]
        private int $startsAt,
        #[ORM\Column(name: 'expires_at', type: Types::BIGINT)]
        private int $expiresAt,
        #[ORM\Column(name: 'canceled_at', type: Types::BIGINT, nullable: true)]
        private ?int $canceledAt = null,
        #[ORM\Column(name: 'revoked_at', type: Types::BIGINT, nullable: true)]
        private ?int $revokedAt = null,
    ) {
        if ($expiresAt <= $startsAt) {
            throw new \InvalidArgumentException('Sync subscription must expire after its start date.');
        }
    }

    public function isActiveAt(int $now): bool
    {
        return $this->startsAt <= $now
            && $now < $this->expiresAt
            && ($this->revokedAt === null || $now < $this->revokedAt);
    }

    public function getStartsAt(): int
    {
        return $this->startsAt;
    }

    public function getExpiresAt(): int
    {
        return $this->expiresAt;
    }

    public function getCanceledAt(): ?int
    {
        return $this->canceledAt;
    }

    public function getRevokedAt(): ?int
    {
        return $this->revokedAt;
    }
}
