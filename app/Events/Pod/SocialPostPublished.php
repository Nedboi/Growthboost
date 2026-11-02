<?php namespace App\Events\Pod;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class SocialPostPublished
{
    use Dispatchable, SerializesModels;

    /**
     * Illuminate\Foundation\Events\Dispatchable::dispatch() is declared with
     * no parameters and uses func_get_args(), so calling
     * SocialPostPublished::dispatch(userId: ...) with named arguments throws
     * "Unknown named parameter". The POD hooks publish with named arguments,
     * so the call is forwarded through a variadic signature here.
     */
    public static function dispatch(...$arguments)
    {
        return event(new static(...$arguments));
    }

    public function __construct(
        public readonly int $userId,
        public readonly ?int $tenantId,
        public readonly int $socialAccountId,
        public readonly string $platform,
        public readonly int $socialPostId,
        public readonly ?string $externalPostId = null,
        public readonly ?string $permalink = null,
        public readonly ?string $caption = null,
        public readonly ?array $media = null,
        public readonly ?string $publishedAt = null,
    ) {}
}
