<?php

namespace App\Services\SocialSync;

use App\Services\SocialSync\Contracts\SocialMediaProviderInterface;
use App\Services\SocialSync\Providers\FacebookSocialProvider;
use App\Services\SocialSync\Providers\InstagramSocialProvider;
use App\Services\SocialSync\Providers\TikTokSocialProvider;
use InvalidArgumentException;

/**
 * SocialProviderRegistry
 *
 * Maps platform slug → provider implementation. Instagram is the first
 * provider; Facebook follows the same contract; TikTok adapters plug in
 * here without touching controllers, jobs, or the sync worker.
 */
class SocialProviderRegistry
{
    /** @var array<string, class-string<SocialMediaProviderInterface>> */
    protected array $map = [
        'instagram' => InstagramSocialProvider::class,
        'facebook' => FacebookSocialProvider::class,
        'tiktok' => TikTokSocialProvider::class,
    ];

    public function register(string $slug, string $providerClass): void
    {
        $this->map[strtolower($slug)] = $providerClass;
    }

    public function has(string $slug): bool
    {
        return isset($this->map[strtolower($slug)]);
    }

    public function get(string $slug): SocialMediaProviderInterface
    {
        $class = $this->map[strtolower($slug)] ?? null;

        if (! $class) {
            throw new InvalidArgumentException("No social provider registered for platform [{$slug}].");
        }

        return app($class);
    }

    /** @return string[] */
    public function slugs(): array
    {
        return array_keys($this->map);
    }
}
