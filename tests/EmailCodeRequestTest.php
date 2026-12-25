<?php

declare(strict_types=1);

namespace App\Tests;

use App\Dto\Auth\SendLoginCode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\TerminableInterface;
use Symfony\Component\Messenger\Transport\InMemory\InMemoryTransport;
use Symfony\Component\Uid\Uuid;

final class EmailCodeRequestTest extends KernelTestCase
{
    public function testRequestAcceptsTheEmailAndQueuesTheMatchingCode(): void
    {
        $kernel = self::bootKernel();
        $container = self::getContainer();
        $connection = $container->get(EntityManagerInterface::class)->getConnection();
        self::assertSame(
            'textlector_test',
            $connection->fetchOne('SELECT current_database()'),
            'Run the test against the dedicated test database.',
        );

        $transport = $container->get('messenger.transport.auth_mail');
        self::assertInstanceOf(InMemoryTransport::class, $transport);
        $connection->beginTransaction();

        try {
            $request = Request::create(
                '/v1/auth/email/request',
                'POST',
                server: ['CONTENT_TYPE' => 'application/json'],
                content: '{"email":"reader@example.test"}',
            );
            $response = $kernel->handle($request);
            if ($kernel instanceof TerminableInterface) {
                $kernel->terminate($request, $response);
            }

            self::assertSame(Response::HTTP_ACCEPTED, $response->getStatusCode(), (string) $response->getContent());
            $data = json_decode($response->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertIsString($data['challengeId'] ?? null);
            self::assertTrue(Uuid::isValid($data['challengeId']));

            $messages = $transport->getSent();
            self::assertCount(1, $messages);
            $message = $messages[0]->getMessage();
            self::assertInstanceOf(SendLoginCode::class, $message);
            self::assertSame($data['challengeId'], $message->challengeId);
        } finally {
            $connection->rollBack();
        }
    }
}
