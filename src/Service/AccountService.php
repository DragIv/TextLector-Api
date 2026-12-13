<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\EmailLoginChallengeRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;

final readonly class AccountService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private UserRepository $users,
        private EmailLoginChallengeRepository $challenges,
    ) {
    }

    public function delete(User $user): void
    {
        $this->entityManager->wrapInTransaction(function () use ($user): void {
            $this->challenges->deleteForEmail($user->getEmail());
            $this->users->remove($user);
        });
    }
}
