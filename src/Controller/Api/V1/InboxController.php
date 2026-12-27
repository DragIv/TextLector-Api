<?php

declare(strict_types=1);

namespace App\Controller\Api\V1;

use App\Dto\Inbox\SubmitInboxLink;
use App\Entity\InboxLink;
use App\Entity\User;
use App\Repository\InboxLinkRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Attribute\MapRequestPayload;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;
use Symfony\Component\Uid\Uuid;

#[Route('/v1/inbox', format: 'json')]
final readonly class InboxController
{
    public function __construct(
        private InboxLinkRepository $links,
        private ClockInterface $clock,
    ) {
    }

    #[Route('', methods: ['POST'])]
    public function submit(#[MapRequestPayload] SubmitInboxLink $submission, #[CurrentUser] User $user): JsonResponse
    {
        $link = new InboxLink(
            Uuid::v7()->toRfc4122(),
            $user,
            $submission->url,
            $submission->title,
            (int) $this->clock->now()->format('Uv'),
        );
        $this->links->add($link);

        return new JsonResponse($link->toArray(), Response::HTTP_CREATED, ['Cache-Control' => 'no-store']);
    }

    #[Route('/{id}', methods: ['DELETE'])]
    public function acknowledge(string $id, #[CurrentUser] User $user): Response
    {
        if (!Uuid::isValid($id)) {
            throw new NotFoundHttpException('Inbox link not found.');
        }

        $this->links->removeForUser($user, Uuid::fromString($id)->toRfc4122());

        return new Response(status: Response::HTTP_NO_CONTENT, headers: ['Cache-Control' => 'no-store']);
    }
}
