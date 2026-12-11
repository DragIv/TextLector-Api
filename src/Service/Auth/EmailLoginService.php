<?php

declare(strict_types=1);

namespace App\Service\Auth;

use App\Dto\Auth\SendLoginCode;
use App\Repository\EmailLoginChallengeRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Messenger\Attribute\AsMessageHandler;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;

final readonly class EmailLoginService
{
    public function __construct(
        private EmailLoginChallengeRepository $challenges,
        private UserRepository $users,
        private EntityManagerInterface $entityManager,
        private AuthRateLimiter $limiter,
        private SessionService $sessions,
        private MessageBusInterface $bus,
        private ClockInterface $clock,
        private MailerInterface $mailer,
        private string $secret,
        private string $mailSecret,
        private string $sender,
        private int $codeTtl,
        private int $codeAttempts,
        private int $resendDelay,
    ) {
        if (strlen($secret) < 32 || strlen($mailSecret) < 32 || hash_equals($secret, $mailSecret)) {
            throw new \LogicException('Configure distinct AUTH_CODE_SECRET and AUTH_MAIL_SECRET of at least 32 bytes.');
        }
    }

    public function request(string $email, string $ip): array
    {
        $email = strtolower(trim($email));
        $this->limiter->request($email, $ip);
        $now = $this->clock->now()->getTimestamp();
        $id = Uuid::v7()->toRfc4122();
        $code = sprintf('%06d', random_int(0, 999999));
        $this->entityManager->wrapInTransaction(function () use ($id, $email, $code, $now): void {
            $this->challenges->saveChallenge($id, $email, $this->hashCode($id, $code), $now + $this->codeTtl);
        });
        $this->bus->dispatch(new SendLoginCode($id, $this->encryptCode($code)));

        return [
            'challengeId' => $id,
            'expiresAt' => ($now + $this->codeTtl) * 1000,
            'resendAfter' => $this->resendDelay,
        ];
    }

    public function verify(string $challengeId, #[\SensitiveParameter] string $code, string $ip): array
    {
        $this->limiter->verify($ip);
        $now = $this->clock->now()->getTimestamp();
        $result = $this->entityManager->wrapInTransaction(function () use ($challengeId, $code, $now): array|BadRequestHttpException {
            $challenge = $this->challenges->findChallenge($challengeId, true);
            if ($challenge === null || $challenge->getConsumedAt() !== null || $challenge->getExpiresAt() <= $now
                || $challenge->getAttempts() >= $this->codeAttempts) {
                return $this->invalidCode();
            }

            $challenge->recordAttempt();
            if (!hash_equals($challenge->getCodeHash(), $this->hashCode($challengeId, $code))) {
                return $this->invalidCode();
            }

            $challenge->consume($now);
            $user = $this->users->findOrCreateUser($challenge->getEmail(), $now);

            return $this->sessions->create($user, $now);
        });

        if ($result instanceof BadRequestHttpException) {
            throw $result;
        }

        return $result;
    }

    private function invalidCode(): BadRequestHttpException
    {
        return new BadRequestHttpException('The code is invalid, expired or no longer available.', headers: ['Cache-Control' => 'no-store']);
    }

    #[AsMessageHandler(fromTransport: 'auth_mail')]
    public function sendCode(SendLoginCode $message): void
    {
        $challenge = $this->challenges->findChallenge($message->challengeId);
        if ($challenge === null || $challenge->getConsumedAt() !== null
            || $challenge->getExpiresAt() <= $this->clock->now()->getTimestamp()
            || $challenge->getAttempts() >= $this->codeAttempts) {
            return;
        }

        $code = $this->decryptCode($message->encryptedCode);
        $minutes = max(1, (int) ceil(($challenge->getExpiresAt() - $this->clock->now()->getTimestamp()) / 60));
        $this->mailer->send((new Email())
            ->from($this->sender)
            ->to($challenge->getEmail())
            ->subject('TextLector sign-in code')
            ->text("Your TextLector sign-in code: ".$code."\n\nIt expires in ".$minutes." minutes. If you did not request it, ignore this email."));
    }

    private function hashCode(string $challengeId, #[\SensitiveParameter] string $code): string
    {
        return hash_hmac('sha256', $challengeId.':'.$code, $this->secret);
    }

    private function encryptCode(#[\SensitiveParameter] string $code): string
    {
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);

        return base64_encode($nonce.sodium_crypto_secretbox($code, $nonce, hash('sha256', $this->mailSecret, true)));
    }

    private function decryptCode(#[\SensitiveParameter] string $encrypted): string
    {
        $value = base64_decode($encrypted, true);
        if ($value === false || strlen($value) < SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES) {
            throw new \UnexpectedValueException('Invalid encrypted login code.');
        }

        $code = sodium_crypto_secretbox_open(
            substr($value, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            substr($value, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES),
            hash('sha256', $this->mailSecret, true),
        );
        if ($code === false) {
            throw new \UnexpectedValueException('Invalid encrypted login code.');
        }

        return $code;
    }
}
