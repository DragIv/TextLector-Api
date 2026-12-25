<?php

declare(strict_types=1);

namespace App\Tests;

use App\Dto\Auth\SendLoginCode;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Clock\Test\ClockSensitiveTrait;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Mime\Email;
use Symfony\Component\Uid\Uuid;

final class EmailLoginTest extends KernelTestCase
{
    use ClockSensitiveTrait;

    private const string EMAIL = 'reader@example.test';

    private KernelInterface $apiKernel;
    private InMemoryTransport $mailQueue;
    private ?Connection $testConnection = null;

    protected function setUp(): void
    {
        $this->apiKernel = self::bootKernel();
        $container = self::getContainer();
        $connection = $container->get(EntityManagerInterface::class)->getConnection();
        self::assertSame(
            'textlector_test',
            $connection->fetchOne('SELECT current_database()'),
            'Run the test against the dedicated test database.',
        );

        $transport = $container->get('messenger.transport.auth_mail');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $this->mailQueue = $transport;
        $connection->beginTransaction();
        $this->testConnection = $connection;
    }

    protected function tearDown(): void
    {
        try {
            $this->testConnection?->rollBack();
        } finally {
            parent::tearDown();
        }
    }

    public function testRequestAcceptsTheEmailAndQueuesTheMatchingCode(): void
    {
        $challengeId = $this->requestCode();

        $messages = $this->mailQueue->getSent();
        self::assertCount(1, $messages);
        $message = $messages[0]->getMessage();
        self::assertInstanceOf(SendLoginCode::class, $message);
        self::assertSame($challengeId, $message->challengeId);
    }

    public function testRequestRejectsAnInvalidEmailWithoutQueuingMail(): void
    {
        $response = $this->postJson('/v1/auth/email/request', ['email' => 'invalid-address']);

        self::assertSame(Response::HTTP_UNPROCESSABLE_ENTITY, $response->getStatusCode(), (string) $response->getContent());
        self::assertSame([], $this->mailQueue->getSent());
    }

    public function testCodeCanOnlyBeRequestedAgainAfterTheCooldown(): void
    {
        $clock = self::mockTime();
        $firstChallengeId = $this->requestCode();
        self::assertCount(1, $this->mailQueue->getSent());
        $this->mailQueue->reset();
        $delay = self::getContainer()->getParameter('auth.resend_delay');
        self::assertIsInt($delay);

        $earlyResponse = $this->postJson('/v1/auth/email/request', ['email' => self::EMAIL]);
        self::assertSame(Response::HTTP_TOO_MANY_REQUESTS, $earlyResponse->getStatusCode(), (string) $earlyResponse->getContent());
        self::assertSame((string) $delay, $earlyResponse->headers->get('Retry-After'));
        self::assertSame([], $this->mailQueue->getSent());

        $clock->sleep($delay);
        $secondChallengeId = $this->requestCode();
        self::assertNotSame($firstChallengeId, $secondChallengeId);
        self::assertCount(1, $this->mailQueue->getSent());
    }

    public function testValidEmailCodeReturnsAnAccessTokenAndARefreshToken(): void
    {
        $challengeId = $this->requestCode();
        $code = $this->readCodeFromQueuedEmail();

        $response = $this->postJson('/v1/auth/email/verify', [
            'challengeId' => $challengeId,
            'code' => $code,
        ]);
        self::assertSame(Response::HTTP_OK, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('Bearer', $data['tokenType'] ?? null);
        foreach (['accessToken', 'refreshToken'] as $name) {
            self::assertIsString($data[$name] ?? null);
            self::assertNotSame('', $data[$name]);
        }
    }

    public function testIncorrectEmailCodeIsRejectedWithoutIssuingTokens(): void
    {
        $challengeId = $this->requestCode();
        $code = $this->readCodeFromQueuedEmail();
        $wrongCode = self::changeFirstDigit($code);

        $response = $this->postJson('/v1/auth/email/verify', [
            'challengeId' => $challengeId,
            'code' => $wrongCode,
        ]);
        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('accessToken', $data);
        self::assertArrayNotHasKey('refreshToken', $data);
    }

    public function testUsedEmailCodeCannotBeVerifiedAgain(): void
    {
        $verification = [
            'challengeId' => $this->requestCode(),
            'code' => $this->readCodeFromQueuedEmail(),
        ];

        $firstResponse = $this->postJson('/v1/auth/email/verify', $verification);
        self::assertSame(Response::HTTP_OK, $firstResponse->getStatusCode(), (string) $firstResponse->getContent());

        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $secondResponse = $this->postJson('/v1/auth/email/verify', $verification);
        self::assertSame(Response::HTTP_BAD_REQUEST, $secondResponse->getStatusCode(), (string) $secondResponse->getContent());
        $data = json_decode($secondResponse->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('accessToken', $data);
        self::assertArrayNotHasKey('refreshToken', $data);
    }

    public function testExpiredEmailCodeIsRejectedWithoutIssuingTokens(): void
    {
        $clock = self::mockTime();
        $verification = [
            'challengeId' => $this->requestCode(),
            'code' => $this->readCodeFromQueuedEmail(),
        ];

        $ttl = self::getContainer()->getParameter('auth.code_ttl');
        self::assertIsInt($ttl);
        $clock->sleep($ttl + 1);
        $response = $this->postJson('/v1/auth/email/verify', $verification);

        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('accessToken', $data);
        self::assertArrayNotHasKey('refreshToken', $data);
    }

    public function testCorrectCodeIsRejectedAfterTooManyIncorrectAttempts(): void
    {
        $challengeId = $this->requestCode();
        $code = $this->readCodeFromQueuedEmail();
        $wrongCode = self::changeFirstDigit($code);
        $limit = self::getContainer()->getParameter('auth.code_attempts');
        self::assertIsInt($limit);

        for ($attempt = 0; $attempt < $limit; ++$attempt) {
            $response = $this->postJson('/v1/auth/email/verify', [
                'challengeId' => $challengeId,
                'code' => $wrongCode,
            ]);
            self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode(), (string) $response->getContent());
        }

        self::getContainer()->get(EntityManagerInterface::class)->clear();

        $response = $this->postJson('/v1/auth/email/verify', [
            'challengeId' => $challengeId,
            'code' => $code,
        ]);
        self::assertSame(Response::HTTP_BAD_REQUEST, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayNotHasKey('accessToken', $data);
        self::assertArrayNotHasKey('refreshToken', $data);
    }

    private static function changeFirstDigit(string $code): string
    {
        return ($code[0] === '0' ? '1' : '0').substr($code, 1);
    }

    private function readCodeFromQueuedEmail(): string
    {
        $messages = $this->mailQueue->getSent();
        self::assertCount(1, $messages);
        self::getContainer()->get(MessageBusInterface::class)->dispatch(
            $messages[0],
            [new ReceivedStamp('auth_mail')],
        );

        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('/\b[0-9]{6}\b/', $email->getTextBody() ?? '', $code));

        return $code[0];
    }

    private function requestCode(): string
    {
        $response = $this->postJson('/v1/auth/email/request', ['email' => self::EMAIL]);
        self::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode(), (string) $response->getContent());
        $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsString($data['challengeId'] ?? null);
        self::assertTrue(Uuid::isValid($data['challengeId']));

        return $data['challengeId'];
    }

    private function postJson(string $path, array $data): Response
    {
        $request = Request::create(
            $path,
            'POST',
            server: ['CONTENT_TYPE' => 'application/json'],
            content: json_encode($data, JSON_THROW_ON_ERROR),
        );
        $response = $this->apiKernel->handle($request);
        if ($this->apiKernel instanceof TerminableInterface) {
            $this->apiKernel->terminate($request, $response);
        }

        return $response;
    }
}
