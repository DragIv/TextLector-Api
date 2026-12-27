<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\InboxLink;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<InboxLink>
 */
final class InboxLinkRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, InboxLink::class);
    }

    public function add(InboxLink $link): void
    {
        $this->getEntityManager()->persist($link);
        $this->getEntityManager()->flush();
    }

    /**
     * @return list<InboxLink>
     */
    public function findPending(User $user): array
    {
        return $this->findBy(['user' => $user], ['createdAt' => 'ASC', 'id' => 'ASC'], 100);
    }

    public function removeForUser(User $user, string $id): void
    {
        $this->createQueryBuilder('link')
            ->delete()
            ->where('link.user = :user')
            ->andWhere('link.id = :id')
            ->setParameter('user', $user)
            ->setParameter('id', $id)
            ->getQuery()
            ->execute();
    }
}
