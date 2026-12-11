<?php

declare(strict_types=1);

namespace App\Command;

use App\Repository\AuthRateLimitRepository;
use App\Repository\AuthSessionRepository;
use App\Repository\EmailLoginChallengeRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'app:auth:cleanup', description: 'Delete expired login challenges, rate limits and sessions')]
final class AuthCleanupCommand extends Command
{
    public function __construct(
        private readonly EmailLoginChallengeRepository $challenges,
        private readonly AuthRateLimitRepository $rateLimits,
        private readonly AuthSessionRepository $sessions,
        private readonly EntityManagerInterface $entityManager,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = $this->clock->now()->getTimestamp();
        $count = $this->entityManager->wrapInTransaction(function () use ($now): int {
            $count = $this->challenges->deleteExpired($now);
            $count += $this->rateLimits->deleteExpired($now);
            $count += $this->sessions->deleteExpired($now);
            $this->entityManager->clear();

            return $count;
        });
        $output->writeln((string) $count);

        return Command::SUCCESS;
    }
}
