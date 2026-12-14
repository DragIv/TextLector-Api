<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Document;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;

final class DocumentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Document::class);
    }

    public function lockLibrary(User $user): void
    {
        $found = $this->getEntityManager()->getConnection()->fetchOne(
            'SELECT id FROM users WHERE id = ? FOR UPDATE',
            [$user->getId()],
        );
        if ($found === false) {
            throw new UnauthorizedHttpException('Bearer', 'The account no longer exists.');
        }
    }

    public function getRevision(User $user): int
    {
        return (int) $this->createQueryBuilder('document')
            ->select('MAX(document.revision)')
            ->where('document.user = :user')->setParameter('user', $user)
            ->getQuery()->getSingleScalarResult();
    }

    public function findDocument(User $user, string $id): ?Document
    {
        return $this->findOneBy(['user' => $user, 'id' => $id]);
    }

    public function save(Document $document): void
    {
        $this->getEntityManager()->persist($document);
    }

    public function findChanges(User $user, int $after): array
    {
        return $this->createQueryBuilder('document')
            ->where('document.user = :user')->setParameter('user', $user)
            ->andWhere('document.revision > :after')->setParameter('after', $after)
            ->orderBy('document.revision', 'ASC')
            ->getQuery()->getResult();
    }
}
