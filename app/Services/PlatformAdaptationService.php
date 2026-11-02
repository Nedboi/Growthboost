<?php

namespace App\Services;

use App\Models\Content;
use Illuminate\Support\Collection;

class PlatformAdaptationService
{
    protected array $platformTemplates = [
        'facebook' => [
            'max_title_length' => 100,
            'max_content_length' => 63206,
            'has_hashtags' => true,
        ],
        'instagram' => [
            'max_title_length' => 100,
            'max_content_length' => 2200,
            'has_hashtags' => true,
        ],
        'linkedin' => [
            'max_title_length' => 300,
            'max_content_length' => 1500,
            'has_hashtags' => true,
        ],
        'twitter' => [
            'max_title_length' => 100,
            'max_content_length' => 280,
            'has_hashtags' => true,
        ],
        'tiktok' => [
            'max_title_length' => 150,
            'max_content_length' => 2200,
            'has_hashtags' => true,
        ],
        'youtube' => [
            'max_title_length' => 150,
            'max_content_length' => 5000,
            'has_hashtags' => false,
        ],
        'website_blog' => [
            'max_title_length' => 200,
            'max_content_length' => null,
            'has_hashtags' => false,
        ],
        'website_product' => [
            'max_title_length' => 200,
            'max_content_length' => null,
            'has_hashtags' => false,
        ],
        'website_news' => [
            'max_title_length' => 200,
            'max_content_length' => null,
            'has_hashtags' => false,
        ],
    ];

    public function adaptContent(Content $content): Collection
    {
        $adapted = collect();

        foreach (array_keys($this->platformTemplates) as $platform) {
            $adapted->put($platform, $this->adaptForPlatform($content, $platform));
        }

        return $adapted;
    }

    protected function adaptForPlatform(Content $content, string $platform): array
    {
        $template = $this->platformTemplates[$platform] ?? $this->platformTemplates['twitter'];

        $adapted = [
            'platform' => $platform,
            'title' => $this->truncate($content->title, $template['max_title_length']),
            'content' => $content->content,
            'excerpt' => $this->generateExcerpt($content, $platform),
            'hashtags' => $this->generateHashtags($content, $platform),
            'tags' => $content->tags ?? [],
            'status' => 'pending',
        ];

        switch ($platform) {
            case 'instagram':
                $adapted['caption'] = $this->optimizeForInstagram($content);
                break;
            case 'tiktok':
                $adapted['caption'] = $this->optimizeForTikTok($content);
                break;
            case 'twitter':
                $adapted['content'] = $this->optimizeForTwitter($content);
                break;
            case 'youtube':
                $adapted['content'] = $this->optimizeForYouTube($content);
                break;
        }

        return $adapted;
    }

    protected function truncate(string $text, ?int $maxLength): string
    {
        if ($maxLength && strlen($text) > $maxLength) {
            return substr($text, 0, $maxLength - 3).'...';
        }

        return $text;
    }

    protected function generateExcerpt(Content $content, string $platform): string
    {
        $maxLength = $this->platformTemplates[$platform]['max_content_length'] ?? 280;
        $content = $content->excerpt ?? $content->content;

        if (strlen($content) > $maxLength) {
            return substr(strip_tags($content), 0, $maxLength - 3).'...';
        }

        return strip_tags($content);
    }

    protected function generateHashtags(Content $content, string $platform): array
    {
        if (! $this->platformTemplates[$platform]['has_hashtags']) {
            return [];
        }

        $hashtags = [];
        $tags = $content->tags ?? [];

        foreach ($tags as $tag) {
            $hashtags[] = '#'.preg_replace('/[^a-zA-Z0-9]/', '', $tag);
        }

        $limits = [
            'twitter' => 2,
            'instagram' => 30,
            'facebook' => 10,
            'linkedin' => 5,
        ];

        return array_slice($hashtags, 0, $limits[$platform] ?? 5);
    }

    protected function optimizeForInstagram(Content $content): string
    {
        $caption = strip_tags($content->excerpt ?? $content->content);

        // Add call-to-action for Instagram
        if (! str_contains($caption, '#')) {
            $caption .= "\n\n#".implode(' #', ['growthboost', 'marketing', 'business']);
        }

        // Add relevant emojis based on content type
        if ($content->type === 'promotion') {
            $caption = '🎉 '.$caption.' 🛒';
        } elseif ($content->type === 'event') {
            $caption = '📅 '.$caption.' 🎊';
        }

        return $caption;
    }

    protected function optimizeForTikTok(Content $content): string
    {
        $caption = strip_tags($content->excerpt ?? $content->content);

        // TikTok style captions with emojis
        $prefixes = ['🔥', '✨', '🚀', '💡', '🎯'];
        $caption = $prefixes[array_rand($prefixes)].' '.$caption;

        return $caption;
    }

    protected function optimizeForTwitter(Content $content): string
    {
        $text = strip_tags($content->excerpt ?? $content->content);

        if (strlen($text) > 200) {
            $text = substr($text, 0, 197).'...';
        }

        return $text;
    }

    protected function optimizeForYouTube(Content $content): string
    {
        $text = strip_tags($content->content);

        $text = preg_replace('/[#@].*\s*/', '', $text);

        return $text;
    }

    public function getAvailablePlatforms(): array
    {
        return array_keys($this->platformTemplates);
    }
}
