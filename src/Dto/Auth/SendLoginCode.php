<?php

declare(strict_types=1);

namespace App\Dto\Auth;

final readonly class SendLoginCode
{
    public function __construct(public string $challengeId, public string $encryptedCode)
    {
    }
}
