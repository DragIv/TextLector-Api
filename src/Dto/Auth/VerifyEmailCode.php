<?php

declare(strict_types=1);

namespace App\Dto\Auth;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class VerifyEmailCode
{
    public function __construct(
        #[Assert\Uuid]
        #[Assert\NotBlank]
        public string $challengeId,
        #[Assert\Regex('/^[0-9]{6}$/D')]
        #[Assert\NotBlank]
        public string $code,
    ) {
    }
}
