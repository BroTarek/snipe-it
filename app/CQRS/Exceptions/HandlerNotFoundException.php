<?php

namespace App\CQRS\Exceptions;

use RuntimeException;

class HandlerNotFoundException extends RuntimeException
{
    public static function forMessage(string $messageClass): self
    {
        return new self("No CQRS handler registered or resolved for [{$messageClass}].");
    }
}
