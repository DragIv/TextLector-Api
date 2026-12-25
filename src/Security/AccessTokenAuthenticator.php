<?php

declare(strict_types=1);

namespace App\Security;

use App\Repository\AuthSessionRepository;
use Lexik\Bundle\JWTAuthenticationBundle\Encoder\JWTEncoderInterface;
use Lexik\Bundle\JWTAuthenticationBundle\Exception\JWTDecodeFailureException;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\AbstractAuthenticator;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Passport;
use Symfony\Component\Security\Http\Authenticator\Passport\SelfValidatingPassport;
use Symfony\Component\Security\Http\EntryPoint\AuthenticationEntryPointInterface;
use Symfony\Component\Uid\Uuid;

final class AccessTokenAuthenticator extends AbstractAuthenticator implements AuthenticationEntryPointInterface
{
    public function __construct(
        private readonly JWTEncoderInterface $encoder,
        private readonly AuthSessionRepository $sessions,
        private readonly ClockInterface $clock,
        private readonly string $issuer,
    ) {
    }

    public function supports(Request $request): bool
    {
        return $request->headers->has('Authorization');
    }

    public function authenticate(Request $request): Passport
    {
        $header = $request->headers->get('Authorization', '');
        if (!preg_match('/^Bearer ([A-Za-z0-9_.-]+)$/iD', $header, $matches) || strlen($matches[1]) > 4096) {
            throw new CustomUserMessageAuthenticationException('invalid_token');
        }
        try {
            $payload = $this->encoder->decode($matches[1]);
        } catch (JWTDecodeFailureException) {
            throw new CustomUserMessageAuthenticationException('invalid_token');
        }

        $now = $this->clock->now()->getTimestamp();
        if (!is_string($payload['sub'] ?? null) || !Uuid::isValid($payload['sub'])
            || !is_string($payload['sid'] ?? null) || !Uuid::isValid($payload['sid'])
            || ($payload['iss'] ?? null) !== $this->issuer
            || !in_array($this->issuer, (array) ($payload['aud'] ?? []), true)
            || !is_int($payload['exp'] ?? null) || $payload['exp'] <= $now
            || !is_int($payload['iat'] ?? null) || $payload['iat'] > $now) {
            throw new CustomUserMessageAuthenticationException('invalid_token');
        }

        $request->attributes->set('_auth_session_id', $payload['sid']);

        return new SelfValidatingPassport(new UserBadge($payload['sub'], function () use ($payload, $now) {
            return $this->sessions->findActiveUser($payload['sid'], $payload['sub'], $now)
                ?? throw new CustomUserMessageAuthenticationException('invalid_token');
        }));
    }

    public function onAuthenticationSuccess(Request $request, TokenInterface $token, string $firewallName): ?Response
    {
        return null;
    }

    public function onAuthenticationFailure(Request $request, AuthenticationException $exception): JsonResponse
    {
        return $this->unauthorized('invalid_token', 'The access token is invalid or expired.');
    }

    public function start(Request $request, ?AuthenticationException $authException = null): Response
    {
        return $this->unauthorized('authentication_required', 'A Bearer access token is required.');
    }

    private function unauthorized(string $code, string $message): JsonResponse
    {
        return new JsonResponse(['code' => $code, 'message' => $message], 401, [
            'WWW-Authenticate' => 'Bearer',
            'Cache-Control' => 'no-store',
        ]);
    }
}
