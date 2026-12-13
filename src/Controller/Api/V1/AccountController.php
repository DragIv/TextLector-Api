<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Entity\User;
use App\Service\AccountService;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class AccountController
{
    #[Route('/v1/account', methods: ['DELETE'], format: 'json')]
    public function delete(#[CurrentUser] User $user, AccountService $accounts): Response
    {
        $accounts->delete($user);

        return new Response(status: 204, headers: ['Cache-Control' => 'no-store']);
    }
}
