<?php

declare(strict_types=1);

namespace App\Dto\Auth;

use Symfony\Component\Validator\Constraints as Assert;

final readonly class RequestEmailCode
{
    public function __construct(
        #[Assert\NotBlank]
        #[Assert\Length(max: 254)]
        #[Assert\Email(mode: 'html5')]
        public string $email,
    ) {
    }
}
