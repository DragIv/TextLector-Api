<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\AuthRateLimit;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

final class AuthRateLimitRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AuthRateLimit::class);
    }

    public function consumeRateLimit(string $key, int $limit, int $window, int $now): int
    {
        $accepted = $this->getEntityManager()->getConnection()->fetchOne(
            'INSERT INTO auth_rate_limits (bucket, hits, expires_at) VALUES (:key, 1, :expires)
             ON CONFLICT (bucket) DO UPDATE SET
                hits = CASE WHEN auth_rate_limits.expires_at <= :now THEN 1 ELSE auth_rate_limits.hits + 1 END,
                expires_at = CASE WHEN auth_rate_limits.expires_at <= :now THEN :expires ELSE auth_rate_limits.expires_at END
             WHERE auth_rate_limits.expires_at <= :now OR auth_rate_limits.hits < :maximum
             RETURNING expires_at',
            ['key' => $key, 'expires' => $now + $window, 'now' => $now, 'maximum' => $limit],
        );

        if ($accepted !== false) {
            return 0;
        }

        return max(1, (int) $this->getEntityManager()->getConnection()->fetchOne('SELECT expires_at FROM auth_rate_limits WHERE bucket = ?', [$key]) - $now);
    }

    public function deleteExpired(int $now): int
    {
        return $this->getEntityManager()->createQuery('DELETE FROM '.AuthRateLimit::class.' rate WHERE rate.expiresAt <= :now')
            ->setParameter('now', $now)->execute();
    }
}
