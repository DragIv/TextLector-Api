<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Entity\SyncSubscription;
use App\Entity\User;
use App\Service\AccountService;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AccountController
{
    #[Route('/v1/account/subscription', methods: ['GET'], format: 'json')]
    public function subscription(
        #[CurrentUser] User $user,
        EntityManagerInterface $entityManager,
        ClockInterface $clock,
    ): JsonResponse {
        $subscription = $entityManager->find(SyncSubscription::class, $user->getId());
        $now = (int) $clock->now()->format('Uv');

        return new JsonResponse([
            'active' => $subscription?->isActiveAt($now) ?? false,
            'startsAt' => $subscription?->getStartsAt(),
            'expiresAt' => $subscription?->getExpiresAt(),
            'canceledAt' => $subscription?->getCanceledAt(),
            'revokedAt' => $subscription?->getRevokedAt(),
        ], headers: ['Cache-Control' => 'no-store']);
    }

    #[Route('/v1/account', methods: ['DELETE'], format: 'json')]
    public function delete(#[CurrentUser] User $user, AccountService $accounts): Response
    {
        $accounts->delete($user);

        return new Response(status: 204, headers: ['Cache-Control' => 'no-store']);
    }
}
