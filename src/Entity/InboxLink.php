<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\InboxLinkRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: InboxLinkRepository::class)]
#[ORM\Table(name: 'inbox_links')]
#[ORM\Index(name: 'inbox_links_user_created_idx', columns: ['user_id', 'created_at', 'id'])]
class InboxLink
{
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::GUID)]
        private readonly string $id,
        #[ORM\ManyToOne(targetEntity: User::class)]
        #[ORM\JoinColumn(name: 'user_id', nullable: false, onDelete: 'CASCADE')]
        private readonly User $user,
        #[ORM\Column(length: 2048)]
        private readonly string $url,
        #[ORM\Column(length: 500, nullable: true)]
        private readonly ?string $title,
        #[ORM\Column(name: 'created_at', type: Types::BIGINT)]
        private readonly int $createdAt,
    ) {
    }

    /**
     * @return array{id: string, url: string, title: ?string, createdAt: int}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'url' => $this->url,
            'title' => $this->title,
            'createdAt' => $this->createdAt,
        ];
    }
}
