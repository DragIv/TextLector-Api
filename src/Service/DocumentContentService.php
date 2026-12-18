<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\Document;
use App\Entity\DocumentContent;
use App\Entity\User;
use App\Repository\DocumentContentRepository;
use App\Repository\DocumentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Uid\Uuid;

final readonly class DocumentContentService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private DocumentRepository $documents,
        private DocumentContentRepository $contents,
    ) {
    }

    public function put(User $user, string $id, string $bytes): void
    {
        $this->entityManager->wrapInTransaction(function () use ($user, $id, $bytes): void {
            $this->documents->lockLibrary($user);
            $document = $this->findDocument($user, $id);
            $content = $this->contents->findForDocument($document);
            if ($content !== null && $content->read() === $bytes) {
                return;
            }

            if ($content === null) {
                $this->entityManager->persist(new DocumentContent(Uuid::v7()->toRfc4122(), $document, $bytes));
            } else {
                $content->replace($bytes);
            }
            $document->setContentVersion($this->documents->getLastSyncRevision($user) + 1);
        });
    }

    public function get(User $user, string $id): string
    {
        $content = $this->contents->findForDocument($this->findDocument($user, $id));
        if ($content === null) {
            throw new NotFoundHttpException('Document content not found.');
        }

        return $content->read();
    }

    public function remove(Document $document): void
    {
        $content = $this->contents->findForDocument($document);
        if ($content !== null) {
            $this->entityManager->remove($content);
        }
    }

    private function findDocument(User $user, string $id): Document
    {
        if (!Uuid::isValid($id)) {
            throw new NotFoundHttpException('Document not found.');
        }
        $document = $this->documents->findDocument($user, Uuid::fromString($id)->toRfc4122());
        if ($document === null || $document->isDeleted()) {
            throw new NotFoundHttpException('Document not found.');
        }

        return $document;
    }
}
