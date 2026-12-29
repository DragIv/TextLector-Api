<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:sync:grant', description: 'Grant Sync access to an existing account')]
final readonly class GrantSyncSubscriptionCommand
{
    private const int MILLISECONDS_PER_DAY = 86_400_000;

    public function __construct(private Connection $connection, private ClockInterface $clock)
    {
    }

    public function __invoke(
        SymfonyStyle $io,
        #[Argument('Account email address')] string $email,
        #[Option('Number of days to grant')] string $days = '1',
    ): int {
        $now = (int) $this->clock->now()->format('Uv');
        $duration = filter_var($days, FILTER_VALIDATE_INT, ['options' => [
            'min_range' => 1,
            'max_range' => intdiv(PHP_INT_MAX - $now, self::MILLISECONDS_PER_DAY),
        ]]);
        if ($duration === false) {
            $io->error('--days must be a positive whole number within the supported date range.');

            return Command::INVALID;
        }

        $expiresAt = $now + $duration * self::MILLISECONDS_PER_DAY;
        $count = $this->connection->executeStatement(
            'INSERT INTO sync_subscriptions (user_id, starts_at, expires_at)
            SELECT id, :now, :expires_at FROM users WHERE email = :email
            ON CONFLICT (user_id) DO UPDATE SET
                starts_at = EXCLUDED.starts_at,
                expires_at = EXCLUDED.expires_at,
                canceled_at = NULL,
                revoked_at = NULL
            WHERE sync_subscriptions.expires_at <= EXCLUDED.starts_at
                OR sync_subscriptions.revoked_at <= EXCLUDED.starts_at',
            ['email' => strtolower(trim($email)), 'now' => $now, 'expires_at' => $expiresAt],
        );
        if ($count === 0) {
            $io->error('Account not found or it already has a current subscription period.');

            return Command::FAILURE;
        }

        $io->success('Sync access granted until '.gmdate('Y-m-d H:i:s', intdiv($expiresAt, 1000)).' UTC.');

        return Command::SUCCESS;
    }
}
