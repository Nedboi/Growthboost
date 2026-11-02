<?php

namespace App\Services\AI\Tools\Concerns;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRisk;

/**
 * Registers LLM-based content generation tools (Phase 3).
 *
 * All six tools route through AiProviderManager (social-media-worker
 * routing), inject tenant brand voice, and return structured JSON.
 * Risk classes: content generation is READ/LOW_RISK_WRITE (drafts only),
 * audit is READ (reads existing synced content).
 */
trait RegistersContentGenerationTools
{
    protected function registerContentGenerationTools(): void
    {
        $this->register('create_reel_script', 'Generate an Instagram Reel script (hook, beats, CTA) from a topic. Tenant brand voice is injected into the prompt.', 'content',
            ['type' => 'object', 'required' => ['topic'], 'properties' => [
                'topic' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000],
                'duration_seconds' => ['type' => 'integer', 'minimum' => 15, 'maximum' => 90],
                'goal' => ['type' => 'string', 'maxLength' => 100],
                'product_id' => ['type' => 'integer', 'minimum' => 1],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->createReelScript($c, $a));

        $this->register('optimize_instagram_caption', 'Optimize an Instagram caption for engagement, length, and brand voice. Returns JSON with optimized_caption, hashtags, cta, changes.', 'content',
            ['type' => 'object', 'required' => ['caption'], 'properties' => [
                'caption' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 5000],
                'platform' => ['type' => 'string', 'maxLength' => 50],
                'goal' => ['type' => 'string', 'maxLength' => 100],
                'product_id' => ['type' => 'integer', 'minimum' => 1],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->optimizeInstagramCaption($c, $a));

        $this->register('create_carousel_outline', 'Plan an Instagram carousel outline (slide-by-slide) from a topic. Returns JSON with slides, cta, hashtags.', 'content',
            ['type' => 'object', 'required' => ['topic'], 'properties' => [
                'topic' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000],
                'slide_count' => ['type' => 'integer', 'minimum' => 2, 'maximum' => 10],
                'goal' => ['type' => 'string', 'maxLength' => 100],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->createCarouselOutline($c, $a));

        $this->register('create_story_sequence', 'Plan an Instagram Story sequence from a topic. Returns JSON with stories, hashtags.', 'content',
            ['type' => 'object', 'required' => ['topic'], 'properties' => [
                'topic' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000],
                'story_count' => ['type' => 'integer', 'minimum' => 2, 'maximum' => 8],
                'goal' => ['type' => 'string', 'maxLength' => 100],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->createStorySequence($c, $a));

        $this->register('repurpose_content', 'Repurpose content from one platform to another. Returns JSON with repurposed_content, adaptation_notes, hashtags, cta.', 'content',
            ['type' => 'object', 'required' => ['source_content', 'target_platform'], 'properties' => [
                'source_content' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 10000],
                'source_platform' => ['type' => 'string', 'maxLength' => 50],
                'target_platform' => ['type' => 'string', 'maxLength' => 50],
                'goal' => ['type' => 'string', 'maxLength' => 100],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->repurposeContent($c, $a));

        $this->register('audit_social_content', 'Audit a synced social post for content quality and brand alignment. Requires an existing social_content_id for this tenant.', 'content',
            ['type' => 'object', 'required' => ['social_content_id'], 'properties' => [
                'social_content_id' => ['type' => 'integer', 'minimum' => 1],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->auditSocialContent($c, $a));
    }
}
