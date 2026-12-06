<?php

namespace App\Services;

use App\Models\Content;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use Illuminate\Support\Collection;

class PublisherService
{
    protected array $platformClasses = [
        'facebook' => \App\Http\Services\Account\facebook\Account::class,
        'instagram' => \App\Http\Services\Account\instagram\Account::class,
        'linkedin' => \App\Http\Services\Account\linkedin\Account::class,
        'twitter' => \App\Http\Services\Account\twitter\Account::class,
        'tiktok' => \App\Http\Services\Account\tiktok\Account::class,
        'youtube' => \App\Http\Services\Account\youtube\Account::class,
        'whatsapp' => \App\Http\Services\Account\whatsapp\Account::class,
    ];

    public function publishToAllPlatforms(Content $content, array $platforms): Collection
    {
        $results = collect([]);

        foreach ($platforms as $platform) {
            $results->push($this->publishToPlatform($content, $platform));
        }

        return $results;
    }

    protected function publishToPlatform(Content $content, string $platform): array
    {
        if (!isset($this->platformClasses[$platform])) {
            return ['status' => 'error', 'message' => 'Unknown platform: ' . $platform];
        }

        $accounts = SocialAccount::whereHas('platform', function ($q) use ($platform) {
                $q->where('slug', $platform);
            })
            ->where('is_connected', 1)
            ->get();

        if ($accounts->isEmpty()) {
            return ['status' => 'error', 'message' => 'No connected accounts for platform: ' . $platform];
        }

        $results = [];
        foreach ($accounts as $account) {
            $results[] = $this->publishToAccount($content, $account, $platform);
        }

        return [
            'status' => 'success',
            'platform' => $platform,
            'results' => $results,
        ];
    }

    protected function publishToFacebook(Content $content): array
    {
        return $this->publishWithAccountService($content, 'facebook');
    }

    protected function publishToInstagram(Content $content): array
    {
        return $this->publishWithAccountService($content, 'instagram');
    }

    protected function publishToLinkedIn(Content $content): array
    {
        return $this->publishWithAccountService($content, 'linkedin');
    }

    protected function publishToTwitter(Content $content): array
    {
        return $this->publishWithAccountService($content, 'twitter');
    }

    protected function publishToTikTok(Content $content): array
    {
        return $this->publishWithAccountService($content, 'tiktok');
    }

    protected function publishWithAccountService(Content $content, string $platform): array
    {
        $accountClass = $this->platformClasses[$platform] ?? null;

        if (!$accountClass || !class_exists($accountClass)) {
            return [
                'status' => 'error',
                'message' => 'Account service not implemented for platform: ' . $platform,
            ];
        }

        $accountService = new $accountClass();

        if (!method_exists($accountService, 'send')) {
            return [
                'status' => 'error',
                'message' => 'Account service does not have send method for platform: ' . $platform,
            ];
        }

        $post = new SocialPost();
        $post->content = $content->content;
        $post->title = $content->title;
        $post->excerpt = $content->excerpt;
        $post->link = $content->url ?? null;
        $post->tags = $content->tags ?? [];

        return $accountService->send($post);
    }

    protected function publishToAccount(Content $content, SocialAccount $account, string $platform): array
    {
        $accountClass = $this->platformClasses[$platform] ?? null;

        if (!$accountClass || !class_exists($accountClass)) {
            return [
                'status' => 'error',
                'message' => 'Account service not implemented for platform: ' . $platform,
            ];
        }

        $accountService = new $accountClass();

        if (!method_exists($accountService, 'send')) {
            return [
                'status' => 'error',
                'message' => 'Account service does not have send method for platform: ' . $platform,
            ];
        }

        $post = new SocialPost();
        $post->content = $content->content;
        $post->title = $content->title;
        $post->excerpt = $content->excerpt;
        $post->link = $content->url ?? null;
        $post->tags = $content->tags ?? [];
        $post->account_id = $account->id;
        $post->platform_id = $account->platform_id;

        try {
            $result = $accountService->send($post);

            if (isset($result['status']) && $result['status'] === true) {
                $post->status = strval(\App\Enums\PostStatus::SUCCESS->value);
                $post->platform_response = $result;
                $post->save();

                return [
                    'status' => 'success',
                    'account_id' => $account->id,
                    'platform' => $platform,
                    'response' => $result,
                ];
            }

            $post->status = strval(\App\Enums\PostStatus::FAILED->value);
            $post->error_message = $result['response'] ?? 'Unknown error';
            $post->save();

            return [
                'status' => 'error',
                'account_id' => $account->id,
                'platform' => $platform,
                'message' => $result['response'] ?? 'Failed to publish',
            ];
        } catch (\Exception $e) {
            $post->status = strval(\App\Enums\PostStatus::FAILED->value);
            $post->error_message = $e->getMessage();
            $post->save();

            return [
                'status' => 'error',
                'account_id' => $account->id,
                'platform' => $platform,
                'message' => $e->getMessage(),
            ];
        }
    }
}
