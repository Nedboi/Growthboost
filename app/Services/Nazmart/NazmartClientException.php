<?php

namespace App\Services\Nazmart;

use Exception;

class NazmartClientException extends Exception
{
    public function __construct(
        string $message,
        public readonly ?int $status = null,
        public readonly ?string $errorCode = null,
        public readonly ?array $body = null,
        public readonly ?string $correlationId = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function isRetryable(): bool
    {
        if ($this->status === null) {
            return true; // network-level failure
        }

        return in_array($this->status, [502, 503, 504], true);
    }
}
