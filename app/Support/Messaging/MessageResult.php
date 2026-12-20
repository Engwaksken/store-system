<?php

namespace App\Support\Messaging;

final class MessageResult
{
    public function __construct(public readonly bool $ok, public readonly ?string $providerId = null, public readonly ?string $error = null, public readonly ?string $cost = null) {}

    public static function failed(string $error): self
    {
        return new self(false, null, $error);
    }
}
