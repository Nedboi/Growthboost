<?php

namespace App\Services\SocialSync\Exceptions;

use Exception;

/**
 * TokenRefreshException
 *
 * Thrown when a social OAuth token cannot be refreshed.
 * $needsReconnect = true means the merchant must reconnect the account
 * (revoked / invalid_grant / OAuth code 190). False means transient
 * (network / 5xx / rate-limit) and the job may retry later.
 */
class TokenRefreshException extends Exception
{
    public function __construct(
        string $message,
        protected bool $needsReconnect = false,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function needsReconnect(): bool
    {
        return $this->needsReconnect;
    }
}
