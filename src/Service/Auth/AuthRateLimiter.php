<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Repository\AuthRateLimitRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;

final readonly class AuthRateLimiter
{
    public function __construct(
        private AuthRateLimitRepository $repository,
        private string $secret,
        private array $limits,
        private int $resendDelay,
        private ClockInterface $clock,
    ) {
    }

    public function request(string $email, string $ip): void
    {
        $this->consume('request-ip:'.$ip, $this->limits['ip_hourly'], 3600);
        $this->consume('email-hour:'.$email, $this->limits['email_hourly'], 3600);
        $this->consume('email-day:'.$email, $this->limits['email_daily'], 86400);
        $this->consume('email-cooldown:'.$email, 1, $this->resendDelay);
        $this->consume('request-global', $this->limits['global_hourly'], 3600);
    }

    public function verify(string $ip): void
    {
        $this->consume('verify-ip:'.$ip, $this->limits['verify_ip'], 900);
    }

    public function refresh(string $ip): void
    {
        $this->consume('refresh-ip:'.$ip, $this->limits['refresh_ip'], 60);
    }

    public function refreshSession(string $sessionId): void
    {
        $this->consume('refresh-session:'.$sessionId, 10, 60);
    }

    private function consume(string $key, int $limit, int $window): void
    {
        $retryAfter = $this->repository->consumeRateLimit(hash_hmac('sha256', $key, $this->secret), $limit, $window, $this->clock->now()->getTimestamp());
        if ($retryAfter > 0) {
            throw new TooManyRequestsHttpException($retryAfter, 'Too many requests. Try again later.', headers: ['Cache-Control' => 'no-store']);
        }
    }
}
