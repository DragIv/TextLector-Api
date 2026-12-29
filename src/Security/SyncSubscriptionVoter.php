<?php

declare(strict_types=1);

namespace App\Security;

use App\Entity\SyncSubscription;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

final class SyncSubscriptionVoter extends Voter
{
    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
    }

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === 'SYNC_SUBSCRIPTION_ACTIVE';
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token): bool
    {
        $user = $token->getUser();
        if (!$user instanceof User) {
            return false;
        }

        $subscription = $this->entityManager->find(SyncSubscription::class, $user->getId());

        return $subscription?->isActiveAt((int) $this->clock->now()->format('Uv')) ?? false;
    }
}
