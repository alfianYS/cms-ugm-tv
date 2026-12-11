<?php

namespace App\Contracts;

final readonly class PublishResult
{
    public function __construct(public string $layoutId, public string $eventId) {}
}
