<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\Sync\SyncLibrary;
use App\Entity\Document;
use App\Entity\PronunciationRule;
use App\Entity\User;
use App\Entity\UserSettings;
use App\Repository\DocumentRepository;
use App\Repository\PronunciationRuleRepository;
use App\Repository\UserSettingsRepository;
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
        private PronunciationRuleRepository $pronunciationRules,
        private UserSettingsRepository $settings,
        private DocumentContentService $contents,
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
            $settings = $this->settings->findForUser($user);
            $revision = $this->documents->getLastSyncRevision($user);
            $after = $dto->cursor === null ? 0 : (int) substr($dto->cursor, 2);
            if ($after > $revision) {
                throw new BadRequestHttpException('The cursor is ahead of this library. Start with a null cursor.');
            }

            foreach ($dto->changes as $change) {
                if ($change['entity'] === 'settings') {
                    $settings ??= new UserSettings($user);
                    if ($settings->merge($change['fields'], $change['updatedAt'])) {
                        $settings->setRevision(++$revision);
                        $this->entityManager->persist($settings);
                    }

                    continue;
                }

                $id = Uuid::fromString($change['id'])->toRfc4122();
                if ($change['entity'] === 'pronunciationRule') {
                    if ($this->applyPronunciationRuleChange($user, $id, $change, $revision + 1)) {
                        ++$revision;
                    }

                    continue;
                }

                $document = $this->documents->findDocument($user, $id);
                $alreadyExists = $document !== null;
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
                    if ($alreadyExists && $document->isDeleted()) {
                        $this->contents->remove($document);
                    }
                    $document->setRevision(++$revision);
                    $this->documents->save($document);
                    $this->entityManager->flush();
                }
            }

            $changes = [];
            foreach ($this->documents->findChanges($user, $after) as $document) {
                $changes[$document->getRevision()] = $document->toArray();
            }
            if ($settings !== null && $settings->getRevision() > $after) {
                $changes[$settings->getRevision()] = $settings->toArray();
            }
            foreach ($this->pronunciationRules->findChanges($user, $after) as $rule) {
                $changes[$rule->getRevision()] = $rule->toArray();
            }
            ksort($changes, SORT_NUMERIC);

            return [
                'cursor' => 'c_'.$revision,
                'changes' => array_values($changes),
            ];
        });
    }

    private function applyPronunciationRuleChange(User $user, string $id, array $change, int $revision): bool
    {
        $rule = $this->pronunciationRules->findRule($user, $id);
        if ($rule === null) {
            if (!isset($change['deletedAt']) && !isset($change['fields']['pattern'], $change['fields']['replacement'], $change['fields']['language'])) {
                throw new UnprocessableEntityHttpException('A new pronunciation rule requires pattern, replacement and language.');
            }
            $rule = new PronunciationRule($user, $id);
        }

        $changed = isset($change['deletedAt'])
            ? $rule->delete($change['deletedAt'])
            : $rule->merge($change['fields'], $change['updatedAt']);
        if ($changed) {
            $rule->setRevision($revision);
            $this->entityManager->persist($rule);
            $this->entityManager->flush();
        }

        return $changed;
    }

    private function validateChange(array $change, int $latestAllowedTime): void
    {
        $entity = $change['entity'] ?? null;
        if ($entity === 'settings') {
            $this->validateSettingsChange($change, $latestAllowedTime);

            return;
        }

        if (array_diff(array_keys($change), ['entity', 'id', 'updatedAt', 'fields', 'deletedAt']) !== []
            || !in_array($entity, ['document', 'pronunciationRule'], true)
            || !is_string($change['id'] ?? null) || !Uuid::isValid($change['id'])) {
            throw new UnprocessableEntityHttpException('Each change must identify a document or pronunciation rule by UUID.');
        }

        $deleted = array_key_exists('deletedAt', $change);
        $timestamp = $deleted ? $change['deletedAt'] : ($change['updatedAt'] ?? null);
        $this->validateTimestamp($timestamp, $latestAllowedTime);
        if ($deleted) {
            if (array_key_exists('fields', $change) || array_key_exists('updatedAt', $change)) {
                throw new UnprocessableEntityHttpException('A deletion accepts only entity, id and deletedAt.');
            }

            return;
        }

        $fields = $change['fields'] ?? null;
        if (!is_array($fields) || $fields === []) {
            throw new UnprocessableEntityHttpException('Fields must be a non-empty object.');
        }
        if ($entity === 'pronunciationRule') {
            $this->validatePronunciationRuleFields($fields);

            return;
        }
        foreach ($fields as $name => $value) {
            $valid = match ($name) {
                'title' => is_string($value) && trim($value) !== '' && mb_strlen($value) <= 500,
                'sourceType' => is_string($value) && preg_match('/^(manual|txt|pdf|epub|fb2|docx|camera|url)$/D', $value) === 1,
                'language' => $this->isValidLanguageCode($value),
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

    private function validatePronunciationRuleFields(array $fields): void
    {
        foreach ($fields as $name => $value) {
            $valid = match ($name) {
                'pattern', 'replacement' => is_string($value) && trim($value) !== '' && mb_strlen($value) <= 500,
                'language' => $this->isValidLanguageCode($value),
                default => false,
            };
            if (!$valid) {
                throw new UnprocessableEntityHttpException('Unknown pronunciation rule field or invalid value: '.$name);
            }
        }
    }

    private function validateSettingsChange(array $change, int $latestAllowedTime): void
    {
        if (array_diff(array_keys($change), ['entity', 'updatedAt', 'fields']) !== []) {
            throw new UnprocessableEntityHttpException('A settings change accepts only entity, updatedAt and fields.');
        }
        $this->validateTimestamp($change['updatedAt'] ?? null, $latestAllowedTime);

        $fields = $change['fields'] ?? null;
        if (!is_array($fields) || $fields === []) {
            throw new UnprocessableEntityHttpException('Settings fields must be a non-empty object.');
        }
        foreach ($fields as $name => $value) {
            $valid = match ($name) {
                'engine', 'voiceId' => is_string($value) && trim($value) !== '' && mb_strlen($value) <= 128 && !str_contains($value, "\x00"),
                'speechSpeed' => (is_int($value) || is_float($value)) && $value >= 0.5 && $value <= 2,
                'fontSize' => is_int($value) && $value >= 12 && $value <= 24,
                'themeMode' => in_array($value, ['system', 'light', 'dark'], true),
                default => false,
            };
            if (!$valid) {
                throw new UnprocessableEntityHttpException('Unknown settings field or invalid value: '.$name);
            }
        }
    }

    private function isValidLanguageCode(mixed $value): bool
    {
        return is_string($value) && strlen($value) <= 64 && preg_match('/^[a-z]{1,8}(?:-[a-z0-9]{1,8})*$/iD', $value) === 1;
    }

    private function validateTimestamp(mixed $timestamp, int $latestAllowedTime): void
    {
        if (!is_int($timestamp) || $timestamp <= 0 || $timestamp > $latestAllowedTime) {
            throw new UnprocessableEntityHttpException('Change time must be UTC milliseconds, at most five minutes in the future.');
        }
    }
}
