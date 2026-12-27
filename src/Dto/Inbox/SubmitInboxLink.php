<?php

declare(strict_types=1);

namespace App\Dto\Inbox;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class SubmitInboxLink
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 2048)]
        #[Assert\Url(protocols: ['http', 'https'])]
        #[Assert\Regex(pattern: '/\x00/', match: false)]
        public string $url,
        #[Assert\Length(max: 500)]
        #[Assert\Regex(pattern: '/\x00/', match: false)]
        public ?string $title = null,
    ) {
    }
}
