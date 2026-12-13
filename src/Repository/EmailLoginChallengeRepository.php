<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\EmailLoginChallenge;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\Query;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class EmailLoginChallengeRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, EmailLoginChallenge::class);
    }

    public function saveChallenge(string $id, string $email, string $hash, int $expiresAt): void
    {
        $this->lockEmail($email);
        $previous = $this->createQueryBuilder('challenge')
            ->where('challenge.email = :email')->setParameter('email', $email)
            ->getQuery()->setHint(Query::HINT_REFRESH, true)
            ->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
        if ($previous !== null) {
            $this->getEntityManager()->remove($previous);
            $this->getEntityManager()->flush();
        }

        $this->getEntityManager()->persist(new EmailLoginChallenge($id, $email, $hash, $expiresAt));
    }

    public function findChallenge(string $id, bool $lock = false): ?EmailLoginChallenge
    {
        $query = $this->createQueryBuilder('challenge')
            ->where('challenge.id = :id')->setParameter('id', $id)->getQuery()
            ->setHint(Query::HINT_REFRESH, true);
        $challenge = $query->getOneOrNullResult();
        if ($challenge === null || !$lock) {
            return $challenge;
        }

        $this->lockEmail($challenge->getEmail());

        return $query->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
    }

    public function deleteForEmail(string $email): void
    {
        $this->lockEmail($email);
        $this->getEntityManager()->createQuery('DELETE FROM '.EmailLoginChallenge::class.' challenge WHERE challenge.email = :email')
            ->setParameter('email', $email)->execute();
    }

    public function deleteExpired(int $now): int
    {
        return $this->getEntityManager()->createQuery('DELETE FROM '.EmailLoginChallenge::class.' challenge WHERE challenge.expiresAt <= :now')
            ->setParameter('now', $now)->execute();
    }

    private function lockEmail(string $email): void
    {
        $this->getEntityManager()->getConnection()->executeQuery(
            'SELECT pg_advisory_xact_lock(hashtextextended(:email, 0))',
            ['email' => $email],
        );
    }
}
