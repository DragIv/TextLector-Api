<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Sync\SyncLibrary;
use App\Entity\Document;
use App\Entity\User;
use App\Repository\DocumentRepository;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;
use Symfony\Component\Uid\Uuid;

final readonly class LibrarySyncService
{
    public function __construct(
        private EntityManagerInterface $entityManager,
        private DocumentRepository $documents,
        private ClockInterface $clock,
    ) {
    }

    public function sync(User $user, SyncLibrary $dto): array
    {
        $latestAllowedTime = (int) $this->clock->now()->format('Uv') + 300000;
        if (!array_is_list($dto->changes)) {
            throw new UnprocessableEntityHttpException('Changes must be a list.');
        }
        foreach ($dto->changes as $change) {
            $this->validateChange($change, $latestAllowedTime);
        }

        return $this->entityManager->wrapInTransaction(function () use ($user, $dto): array {
            $this->documents->lockLibrary($user);
            $revision = $this->documents->getRevision($user);
            $after = $dto->cursor === null ? 0 : (int) substr($dto->cursor, 2);
            if ($after > $revision) {
                throw new BadRequestHttpException('The cursor is ahead of this library. Start with a null cursor.');
            }

            foreach ($dto->changes as $change) {
                $id = Uuid::fromString($change['id'])->toRfc4122();
                $document = $this->documents->findDocument($user, $id);
                if ($document === null) {
                    if (!isset($change['deletedAt']) && count(array_intersect(['title', 'sourceType', 'createdAt'], array_keys($change['fields']))) !== 3) {
                        throw new UnprocessableEntityHttpException('A new document requires title, sourceType and createdAt.');
                    }
                    $document = new Document($user, $id);
                }

                $changed = isset($change['deletedAt'])
                    ? $document->delete($change['deletedAt'])
                    : $document->merge($change['fields'], $change['updatedAt']);
                if ($changed) {
                    $document->setRevision(++$revision);
                    $this->documents->save($document);
                    $this->entityManager->flush();
                }
            }

            $documents = $this->documents->findChanges($user, $after);
            $cursor = $documents === [] ? $after : $documents[array_key_last($documents)]->getRevision();

            return [
                'cursor' => 'c_'.$cursor,
                'changes' => array_map(static fn (Document $document): array => $document->toArray(), $documents),
            ];
        });
    }

    private function validateChange(array $change, int $latestAllowedTime): void
    {
        if (array_diff(array_keys($change), ['entity', 'id', 'updatedAt', 'fields', 'deletedAt']) !== []
            || ($change['entity'] ?? null) !== 'document'
            || !is_string($change['id'] ?? null) || !Uuid::isValid($change['id'])) {
            throw new UnprocessableEntityHttpException('Each change must identify a document by UUID.');
        }

        $deleted = array_key_exists('deletedAt', $change);
        $timestamp = $deleted ? $change['deletedAt'] : ($change['updatedAt'] ?? null);
        if (!is_int($timestamp) || $timestamp <= 0 || $timestamp > $latestAllowedTime) {
            throw new UnprocessableEntityHttpException('Change time must be UTC milliseconds, at most five minutes in the future.');
        }
        if ($deleted) {
            if (array_key_exists('fields', $change) || array_key_exists('updatedAt', $change)) {
                throw new UnprocessableEntityHttpException('A deletion accepts only entity, id and deletedAt.');
            }

            return;
        }

        $fields = $change['fields'] ?? null;
        if (!is_array($fields) || $fields === []) {
            throw new UnprocessableEntityHttpException('Document fields must be a non-empty object.');
        }
        foreach ($fields as $name => $value) {
            $valid = match ($name) {
                'title' => is_string($value) && trim($value) !== '' && mb_strlen($value) <= 500,
                'sourceType' => is_string($value) && preg_match('/^(manual|txt|pdf|epub|fb2|docx|camera|url)$/D', $value) === 1,
                'isFavorite' => is_bool($value),
                'createdAt', 'lastOpenedAt' => is_int($value) && $value >= 0 && $value <= $latestAllowedTime,
                'wordCount', 'estimatedReadingMinutes', 'totalParagraphs', 'lastParagraphIndex' => is_int($value) && $value >= 0 && $value <= 2147483647,
                default => false,
            };
            if (!$valid) {
                throw new UnprocessableEntityHttpException('Unknown document field or invalid value: '.$name);
            }
        }
    }
}
