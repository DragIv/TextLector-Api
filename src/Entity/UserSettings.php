<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\UserSettingsRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: UserSettingsRepository::class)]
#[ORM\Table(name: 'user_settings')]
class UserSettings
{
    #[ORM\Column(type: Types::JSONB)]
    private array $fields = [];

    #[ORM\Column(name: 'field_updated_at', type: Types::JSONB)]
    private array $fieldUpdatedAt = [];

    #[ORM\Column(type: Types::BIGINT)]
    private int $revision = 0;

    public function __construct(
        #[ORM\Id]
        #[ORM\OneToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
        private User $user,
    ) {
    }

    public function merge(array $fields, int $updatedAt): bool
    {
        $changed = false;
        foreach ($fields as $name => $value) {
            if ($updatedAt > ($this->fieldUpdatedAt[$name] ?? 0)) {
                $this->fields[$name] = $value;
                $this->fieldUpdatedAt[$name] = $updatedAt;
                $changed = true;
            }
        }

        return $changed;
    }

    public function setRevision(int $revision): void
    {
        $this->revision = $revision;
    }

    public function getRevision(): int
    {
        return $this->revision;
    }

    public function toArray(): array
    {
        return [
            'entity' => 'settings',
            'updatedAt' => max($this->fieldUpdatedAt),
            'fields' => $this->fields,
            'fieldUpdatedAt' => $this->fieldUpdatedAt,
        ];
    }
}
