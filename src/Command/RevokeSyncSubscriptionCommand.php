<?php

declare(strict_types=1);

namespace App\Command;

use Doctrine\DBAL\Connection;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\Argument;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(name: 'app:sync:revoke', description: 'Revoke Sync access for an existing account')]
final readonly class RevokeSyncSubscriptionCommand
{
    public function __construct(private Connection $connection, private ClockInterface $clock)
    {
    }

    public function __invoke(SymfonyStyle $io, #[Argument('Account email address')] string $email): int
    {
        $now = (int) $this->clock->now()->format('Uv');
        $count = $this->connection->executeStatement(
            'UPDATE sync_subscriptions AS subscription
            SET revoked_at = :now
            FROM users
            WHERE subscription.user_id = users.id
                AND users.email = :email
                AND subscription.expires_at > :now
                AND (subscription.revoked_at IS NULL OR subscription.revoked_at > :now)',
            ['email' => strtolower(trim($email)), 'now' => $now],
        );
        if ($count === 0) {
            $io->error('Account not found or it has no subscription to revoke.');

            return Command::FAILURE;
        }

        $io->success('Sync access revoked.');

        return Command::SUCCESS;
    }
}
