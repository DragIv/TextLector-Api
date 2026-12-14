<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Dto\Sync\SyncLibrary;
use App\Entity\User;
use App\Service\LibrarySyncService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class SyncController
{
    #[Route('/v1/sync', methods: ['POST'], format: 'json')]
    public function sync(#[MapRequestPayload] SyncLibrary $dto, #[CurrentUser] User $user, LibrarySyncService $library): JsonResponse
    {
        return new JsonResponse($library->sync($user, $dto), headers: ['Cache-Control' => 'no-store']);
    }
}
