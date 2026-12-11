<?php

declare(strict_types=1);

namespace App\Controller\Api\V1\Auth;

use App\Dto\Auth\RequestEmailCode;
use App\Dto\Auth\VerifyEmailCode;
use App\Service\Auth\EmailLoginService;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\Routing\Attribute\Route;

final class EmailController extends AbstractController
{
    #[Route('/v1/auth/email/request', methods: ['POST'], format: 'json')]
    public function request(#[MapRequestPayload] RequestEmailCode $dto, Request $request, EmailLoginService $login): JsonResponse
    {
        return $this->json($login->request($dto->email, $request->getClientIp() ?? 'unknown'), 202, ['Cache-Control' => 'no-store']);
    }

    #[Route('/v1/auth/email/verify', methods: ['POST'], format: 'json')]
    public function verify(#[MapRequestPayload] VerifyEmailCode $dto, Request $request, EmailLoginService $login): JsonResponse
    {
        return $this->json($login->verify($dto->challengeId, $dto->code, $request->getClientIp() ?? 'unknown'), 200, ['Cache-Control' => 'no-store']);
    }
}
