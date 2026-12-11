<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Entity\AuthSession;
use App\Entity\User;
use App\Repository\AuthSessionRepository;
use Doctrine\ORM\EntityManagerInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\TooManyRequestsHttpException;
use Symfony\Component\HttpKernel\Exception\UnauthorizedHttpException;
use Symfony\Component\Uid\Uuid;

final readonly class SessionService
{
    public function __construct(
        private AuthSessionRepository $sessions,
        private EntityManagerInterface $entityManager,
        private JWTEncoderInterface $encoder,
        private AuthRateLimiter $limiter,
        private ClockInterface $clock,
        private int $accessTtl,
        private int $refreshTtl,
        private string $issuer,
    ) {
    }

    public function create(User $user, int $now): array
    {
        $sessionId = Uuid::v7()->toRfc4122();
        $session = $this->sessions->createSession($sessionId, $user, $now, $now + $this->refreshTtl);

        return $this->issue($session, $now);
    }

    public function refresh(#[\SensitiveParameter] string $refreshToken, string $ip): array
    {
        $this->limiter->refresh($ip);
        $now = $this->clock->now()->getTimestamp();
        $hash = hash('sha256', $refreshToken);
        $result = $this->entityManager->wrapInTransaction(function () use ($hash, $now): array|HttpExceptionInterface {
            $session = $this->sessions->lockSessionByRefreshToken($hash);
            if ($session === null || $session->getRevokedAt() !== null || $session->getExpiresAt() <= $now) {
                return $this->invalidRefresh();
            }

            try {
                $this->limiter->refreshSession($session->getId());
            } catch (TooManyRequestsHttpException $error) {
                return $error;
            }

            return $this->issue($session, $now);
        });

        if ($result instanceof HttpExceptionInterface) {
            throw $result;
        }

        return $result;
    }

    public function logout(string $sessionId): void
    {
        $now = $this->clock->now()->getTimestamp();
        $this->entityManager->wrapInTransaction(fn () => $this->sessions->revoke($sessionId, $now));
    }

    private function issue(AuthSession $session, int $now): array
    {
        $accessToken = $this->encoder->encode([
            'sub' => $session->getUser()->getId(),
            'sid' => $session->getId(),
            'iss' => $this->issuer,
            'aud' => $this->issuer,
            'iat' => $now,
            'exp' => $now + $this->accessTtl,
        ]);
        $refreshToken = bin2hex(random_bytes(32));
        $session->rotateRefreshToken(hash('sha256', $refreshToken), $now + $this->refreshTtl);

        return [
            'accessToken' => $accessToken,
            'refreshToken' => $refreshToken,
            'tokenType' => 'Bearer',
            'expiresIn' => $this->accessTtl,
            'refreshExpiresAt' => ($now + $this->refreshTtl) * 1000,
        ];
    }

    private function invalidRefresh(): UnauthorizedHttpException
    {
        return new UnauthorizedHttpException('Bearer', 'The session cannot be refreshed. Sign in again.', headers: ['Cache-Control' => 'no-store']);
    }
}
