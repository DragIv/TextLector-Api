<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Dto\Sync\SyncLibrary;
use App\Entity\InboxLink;
use App\Entity\User;
use App\Repository\InboxLinkRepository;
use App\Service\LibrarySyncService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class SyncController
{
    #[Route('/v1/sync', methods: ['POST'], format: 'json')]
    public function sync(
        #[MapRequestPayload] SyncLibrary $dto,
        #[CurrentUser] User $user,
        LibrarySyncService $library,
        InboxLinkRepository $links,
    ): JsonResponse {
        $result = $library->sync($user, $dto);
        if ($dto->includeInbox) {
            $result['inbox'] = array_map(static fn (InboxLink $link): array => $link->toArray(), $links->findPending($user));
        }

        return new JsonResponse($result, headers: ['Cache-Control' => 'no-store']);
    }
}
