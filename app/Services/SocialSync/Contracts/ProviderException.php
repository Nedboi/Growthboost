<?php

namespace App\Services\SocialSync\Contracts;

/**
 * ProviderException
 *
 * Typed failure from a SocialMediaProviderInterface implementation.
 * $category drives caller behaviour without string-matching:
 * - auth:      token revoked/expired/invalid → reconnect UX (TokenVault flags).
 * - rate_limit: 429 / quota → back off, retry later, record partial run.
 * - transient: network / 5xx / malformed page → retry later.
 * - config:    missing platform credentials / misconfiguration → admin fix.
 */
class ProviderException extends \RuntimeException
{
    public const AUTH = 'auth';
    public const RATE_LIMIT = 'rate_limit';
    public const TRANSIENT = 'transient';
    public const CONFIG = 'config';

    public function __construct(
        string $message,
        protected string $category = self::TRANSIENT,
        ?\Throwable $previous = null
    ) {
        parent::__construct($message, 0, $previous);
    }

    public function category(): string
    {
        return $this->category;
    }

    public function isAuth(): bool
    {
        return $this->category === self::AUTH;
    }

    public function isRateLimit(): bool
    {
        return $this->category === self::RATE_LIMIT;
    }
}
