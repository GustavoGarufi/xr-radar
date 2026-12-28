<?php

namespace App\Services;

use RuntimeException;

class CollectorException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly bool $retryable,
        public readonly ?int $retryAfterSeconds = null,
        public readonly ?string $quotaResetAt = null,
        public readonly ?string $quotaResource = null,
    ) {
        parent::__construct($message);
    }
}
