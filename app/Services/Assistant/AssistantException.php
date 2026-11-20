<?php

namespace App\Services\Assistant;

use RuntimeException;

/**
 * The Claude API could not answer. `retryable` is true for outages, timeouts and rate limits
 * (try again later) and false for rejected requests (wrong key, bad request).
 */
class AssistantException extends RuntimeException
{
    public function __construct(public string $reason, public bool $retryable = false)
    {
        parent::__construct($reason);
    }
}
