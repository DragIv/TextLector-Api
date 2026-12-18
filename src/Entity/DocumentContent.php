<?php

declare(strict_types=1);

namespace App\Entity;

use App\Repository\DocumentContentRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity(repositoryClass: DocumentContentRepository::class)]
#[ORM\Table(name: 'document_contents')]
#[ORM\UniqueConstraint(name: 'document_contents_document_key', columns: ['user_id', 'document_id'])]
class DocumentContent
{
    #[ORM\Column(type: Types::BLOB)]
    private mixed $bytes;

    public function __construct(
        #[ORM\Id]
        #[ORM\Column(type: Types::GUID)]
        private string $id,
        #[ORM\OneToOne(targetEntity: Document::class)]
        #[ORM\JoinColumn(name: 'user_id', referencedColumnName: 'user_id', nullable: false, onDelete: 'CASCADE')]
        #[ORM\JoinColumn(name: 'document_id', referencedColumnName: 'id', nullable: false, onDelete: 'CASCADE')]
        private Document $document,
        string $bytes,
    ) {
        $this->bytes = $bytes;
    }

    public function replace(string $bytes): void
    {
        $this->bytes = $bytes;
    }

    public function read(): string
    {
        if (is_string($this->bytes)) {
            return $this->bytes;
        }

        $bytes = stream_get_contents($this->bytes, offset: 0);
        if ($bytes === false) {
            throw new \RuntimeException('Unable to read document content.');
        }

        return $bytes;
    }
}
