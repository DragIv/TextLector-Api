<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AuthSession;
use App\Entity\User;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class AuthSessionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuthSession::class);
    }

    public function createSession(string $id, User $user, int $now, int $expiresAt): AuthSession
    {
        $session = new AuthSession($id, $user, $now, $expiresAt);
        $this->getEntityManager()->persist($session);

        return $session;
    }

    public function lockSessionByRefreshToken(string $hash): ?AuthSession
    {
        return $this->createQueryBuilder('session')
            ->where('session.refreshTokenHash = :hash')->setParameter('hash', $hash)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
    }

    public function revoke(string $sessionId, int $now): void
    {
        $this->findSession($sessionId, true)?->revoke($now);
    }

    public function findActiveUser(string $sessionId, string $userId, int $now): ?User
    {
        $session = $this->createQueryBuilder('session')->addSelect('user')
            ->join('session.user', 'user')
            ->where('session.id = :sessionId')->andWhere('user.id = :userId')
            ->andWhere('session.revokedAt IS NULL')->andWhere('session.expiresAt > :now')
            ->setParameter('sessionId', $sessionId)->setParameter('userId', $userId)->setParameter('now', $now)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)->getOneOrNullResult();

        return $session?->getUser();
    }

    public function deleteExpired(int $now): int
    {
        return $this->getEntityManager()->createQuery('DELETE FROM '.AuthSession::class.' session WHERE session.expiresAt <= :now OR session.revokedAt IS NOT NULL')
            ->setParameter('now', $now)->execute();
    }

    private function findSession(string $id, bool $lock): ?AuthSession
    {
        $query = $this->createQueryBuilder('session')
            ->where('session.id = :id')->setParameter('id', $id)->getQuery()
            ->setHint(Query::HINT_REFRESH, true);
        if ($lock) {
            $query->setLockMode(LockMode::PESSIMISTIC_WRITE);
        }

        return $query->getOneOrNullResult();
    }
}
