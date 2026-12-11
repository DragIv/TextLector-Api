<?php

declare(strict_types=1);

namespace App\Dto\Auth;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RefreshSession
{
    public function __construct(
        #[Assert\Regex('/^[a-f0-9]{64}$/D')]
        #[Assert\NotBlank]
        public string $refreshToken,
    ) {
    }
}
