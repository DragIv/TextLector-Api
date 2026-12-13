<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Symfony\Component\Uid\Uuid;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class UserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findOrCreateUser(string $email, int $now): User
    {
        $this->lockEmail($email);
        $user = $this->findOneBy(['email' => $email]);
        if ($user === null) {
            $user = new User(Uuid::v7()->toRfc4122(), $email, $now);
            $this->getEntityManager()->persist($user);
        }

        return $user;
    }

    public function remove(User $user): void
    {
        $this->getEntityManager()->remove($user);
    }

    private function lockEmail(string $email): void
    {
        $this->getEntityManager()->getConnection()->executeQuery(
            'SELECT pg_advisory_xact_lock(hashtextextended(:email, 0))',
            ['email' => $email],
        );
    }
}
