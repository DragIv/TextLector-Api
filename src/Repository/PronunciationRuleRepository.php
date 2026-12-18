<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\PronunciationRule;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class PronunciationRuleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, PronunciationRule::class);
    }

    public function getRevision(User $user): int
    {
        return (int) $this->createQueryBuilder('rule')
            ->select('MAX(rule.revision)')
            ->where('rule.user = :user')->setParameter('user', $user)
            ->getQuery()->getSingleScalarResult();
    }

    public function findRule(User $user, string $id): ?PronunciationRule
    {
        return $this->findOneBy(['user' => $user, 'id' => $id]);
    }

    public function findChanges(User $user, int $after): array
    {
        return $this->createQueryBuilder('rule')
            ->where('rule.user = :user')->setParameter('user', $user)
            ->andWhere('rule.revision > :after')->setParameter('after', $after)
            ->getQuery()->getResult();
    }
}
