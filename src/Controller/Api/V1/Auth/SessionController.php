<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Auth;

use App\Dto\Auth\RefreshSession;
use App\Service\Auth\SessionService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class SessionController extends AbstractController
{
    #[Route('/v1/auth/refresh', methods: ['POST'], format: 'json')]
    public function refresh(#[MapRequestPayload] RefreshSession $dto, Request $request, SessionService $sessions): JsonResponse
    {
        return $this->json($sessions->refresh($dto->refreshToken, $request->getClientIp() ?? 'unknown'), 200, ['Cache-Control' => 'no-store']);
    }

    #[Route('/v1/auth/logout', methods: ['POST'], format: 'json')]
    public function logout(Request $request, SessionService $sessions): Response
    {
        $sessions->logout($request->attributes->get('_auth_session_id'));

        return new Response(status: 204, headers: ['Cache-Control' => 'no-store']);
    }
}
