<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DocumentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DocumentRepository::class)]
#[ORM\Table(name: 'documents')]
#[ORM\UniqueConstraint(name: 'documents_user_revision', columns: ['user_id', 'revision'])]
class Document
{
    #[ORM\Column(type: Types::JSONB)]
    private array $fields = [];

    #[ORM\Column(name: 'field_updated_at', type: Types::JSONB)]
    private array $fieldUpdatedAt = [];

    #[ORM\Column(name: 'updated_at', type: Types::BIGINT)]
    private int $updatedAt = 0;

    #[ORM\Column(name: 'deleted_at', type: Types::BIGINT, nullable: true)]
    private ?int $deletedAt = null;

    #[ORM\Column(type: Types::BIGINT)]
    private int $revision = 0;

    #[ORM\Column(name: 'content_version', type: Types::BIGINT, nullable: true)]
    private ?int $contentVersion = null;

    public function __construct(
        #[ORM\Id]
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
        private User $user,
        #[ORM\Id]
        #[ORM\Column(type: Types::GUID)]
        private string $id,
    ) {
    }

    public function merge(array $fields, int $updatedAt): bool
    {
        if ($this->deletedAt !== null) {
            return false;
        }

        $changed = false;
        foreach ($fields as $name => $value) {
            if ($updatedAt > ($this->fieldUpdatedAt[$name] ?? 0)) {
                $this->fields[$name] = $value;
                $this->fieldUpdatedAt[$name] = $updatedAt;
                $changed = true;
            }
        }
        if ($changed) {
            $this->updatedAt = max($this->updatedAt, $updatedAt);
        }

        return $changed;
    }

    public function delete(int $deletedAt): bool
    {
        if ($this->deletedAt !== null || $deletedAt < $this->updatedAt) {
            return false;
        }

        $this->deletedAt = $deletedAt;
        $this->updatedAt = $deletedAt;
        $this->fields = [];
        $this->fieldUpdatedAt = [];

        return true;
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt !== null;
    }

    public function setRevision(int $revision): void
    {
        $this->revision = $revision;
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    public function setContentVersion(int $revision): void
    {
        $this->contentVersion = $revision;
        $this->revision = $revision;
    }

    public function toArray(): array
    {
        if ($this->deletedAt !== null) {
            return ['entity' => 'document', 'id' => $this->id, 'deletedAt' => $this->deletedAt];
        }

        $document = [
            'entity' => 'document',
            'id' => $this->id,
            'updatedAt' => $this->updatedAt,
            'fields' => $this->fields,
            'fieldUpdatedAt' => $this->fieldUpdatedAt,
        ];
        if ($this->contentVersion !== null) {
            $document['contentVersion'] = $this->contentVersion;
        }

        return $document;
    }
}
