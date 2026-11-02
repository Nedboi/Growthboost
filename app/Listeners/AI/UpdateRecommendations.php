<?php

namespace App\Listeners\AI;

use App\Events\AI\ContentAnalyzed;
use App\Models\AiRecommendation;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;

class UpdateRecommendations implements ShouldQueue
{
    use InteractsWithQueue;

    public int $tries = 2;
    public int $timeout = 60;

    public function handle(ContentAnalyzed $event): void
    {
        $tenant = $event->tenant;
        $contentId = $event->contentId;
        $analysis = $event->analysis;

        $recommendations = $this->generateRecommendations($event);

        foreach ($recommendations as $recommendation) {
            AiRecommendation::create([
                'tenant_id' => $tenant->id,
                'content_id' => $contentId,
                'type' => $recommendation['type'],
                'title' => $recommendation['title'],
                'description' => $recommendation['description'],
                'priority' => $recommendation['priority'],
                'status' => 'pending',
                'confidence' => $event->confidence,
            ]);
        }
    }

    protected function generateRecommendations(ContentAnalyzed $event): array
    {
        $recommendations = [];
        $analysis = $event->analysis;

        if (isset($analysis['engagement_score']) && $analysis['engagement_score'] < 50) {
            $recommendations[] = [
                'type' => 'improvement',
                'title' => 'Low Engagement Detected',
                'description' => 'This content has low engagement potential. Consider optimizing the headline, adding a call-to-action, or improving the visual elements.',
                'priority' => 2,
            ];
        }

        if (isset($analysis['seo_score']) && $analysis['seo_score'] < 70) {
            $recommendations[] = [
                'type' => 'seo',
                'title' => 'SEO Optimization Needed',
                'description' => 'This content needs SEO improvements. Review keyword usage, meta description, and on-page elements.',
                'priority' => 1,
            ];
        }

        if (isset($analysis['sentiment']) && $analysis['sentiment'] === 'negative') {
            $recommendations[] = [
                'type' => 'content',
                'title' => 'Negative Sentiment Detected',
                'description' => 'This content contains negative sentiment. Review and adjust the tone for better audience reception.',
                'priority' => 2,
            ];
        }

        return $recommendations;
    }
}