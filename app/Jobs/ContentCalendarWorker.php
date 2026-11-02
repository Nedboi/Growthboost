<?php

namespace App\Jobs;

use App\Models\Tenant;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ContentCalendarWorker implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public function __construct(
        public readonly Tenant $tenant
    ) {}

    public function handle(): void
    {
        if (!$this->tenant->business_profiles()->exists()) {
            return;
        }

        $profile = $this->tenant->businessProfiles()->first();
        $goals = $profile->goals ?? [];
        $background = $profile->brand_personality ?? [];

        $calendar = $this->generate30DayCalendar($profile, $goals, $background);

        $profile->update([
            'content_strategy' => array_merge(
                $profile->content_strategy ?? [],
                ['content_calendar' => $calendar, 'generated_at' => now()]
            ),
        ]);
    }

    protected function generate30DayCalendar($profile, array $goals, array $background): array
    {
        $calendar = [];
        $platforms = ['instagram', 'facebook', 'website'];
        $contentTypes = [
            'monday' => 'motivational',
            'tuesday' => 'educational',
            'wednesday' => 'product_spotlight',
            'thursday' => 'testimonial',
            'friday' => 'promotional',
            'saturday' => 'behind_the_scenes',
            'sunday' => 'community',
        ];

        for ($day = 1; $day <= 30; $day++) {
            $date = now()->addDays($day);
            $weekday = strtolower($date->format('l'));
            $contentType = $contentTypes[$weekday] ?? 'general';

            $calendar[$date->format('Y-m-d')] = array_map(function ($platform) use ($date, $contentType, $profile) {
                return [
                    'platform' => $platform,
                    'type' => $contentType,
                    'title' => $this->generatePostTitle($contentType, $profile, $date),
                    'content' => $this->generatePostContent($contentType, $profile),
                    'hashtags' => $this->generateHashtagsForType($contentType, $profile),
                    'scheduled_at' => $date->copy()->setTime(9, 0),
                    'status' => 'draft',
                ];
            }, $platforms);
        }

        return $calendar;
    }

    protected function generatePostTitle(string $type, $profile, $date): string
    {
        $titles = [
            'motivational' => "Monday Motivation for {$profile->business_name}",
            'educational' => "Learn Something New - {$profile->business_name} Tips",
            'product_spotlight' => "Product Spotlight: What Makes Us Unique",
            'testimonial' => "Happy Customer Love! {$profile->business_name}",
            'promotional' => "Special Offer Just For You!",
            'behind_the_scenes' => "Behind the Scenes at {$profile->business_name}",
            'community' => "Community Spotlight",
            'general' => "Good Day from {$profile->business_name}",
        ];

        return $titles[$type] ?? $titles['general'];
    }

    protected function generatePostContent(string $type, $profile): string
    {
        $descriptions = [
            'motivational' => "Start your week right with some motivation from our team at {$profile->business_name}. We're here to help you achieve your goals!",
            'educational' => "Did you know? Here are some tips from {$profile->business_name} that can help improve your daily routine.",
            'product_spotlight' => "We're proud to showcase one of our favorite products/services at {$profile->business_name}. Quality you can trust!",
            'testimonial' => "Don't just take our word for it! Hear what our amazing customers are saying about {$profile->business_name}.",
            'promotional' => "Special offer just for you! Visit us at {$profile->business_name} and enjoy exclusive deals.",
            'behind_the_scenes' => "Come take a peek behind the curtain at {$profile->business_name} and see what makes us special.",
            'community' => "We love hearing from our community! Thank you for being part of the {$profile->business_name} family.",
        ];

        return $descriptions[$type] ?? $descriptions['general'];
    }

    protected function generateHashtagsForType(string $type, $profile): array
    {
        $baseTags = ['#business', '#growth', '#success'];
        $typeSpecific = [
            'motivational' => ['#motivation', '#MondayMotivation', '#inspiration'],
            'educational' => ['#learn', '#education', '#tips'],
            'product_spotlight' => ['#product', '#newarrival', '#featured'],
            'testimonial' => ['#review', '#customerlove', '#recommend'],
            'promotional' => ['#deal', '#offer', '#sale', '#discount'],
            'behind_the_scenes' => ['#behindthescenes', '#team', '#culture'],
            'community' => ['#community', '#family', '#together'],
        ];

        return array_unique(array_merge(
            $baseTags,
            $typeSpecific[$type] ?? []
        ));
    }
}