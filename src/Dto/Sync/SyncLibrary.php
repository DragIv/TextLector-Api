<?php

declare(strict_types=1);

namespace App\Dto\Sync;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SyncLibrary
{
    public function __construct(
        #[Assert\NotBlank(allowNull: true)]
        #[Assert\Regex('/^c_(0|[1-9][0-9]{0,17})$/D')]
        public ?string $cursor = null,
        #[Assert\Count(max: 100)]
        #[Assert\All([new Assert\Type('array')])]
        public array $changes = [],
        public bool $includeInbox = false,
    ) {
    }
}
