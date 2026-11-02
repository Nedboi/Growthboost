<?php

namespace App\Services\AI\Tools\Concerns;

use App\Models\Product;
use App\Models\SocialContent;
use App\Models\TenantBrandProfile;
use App\Contracts\AI\AiProviderRequest;
use App\Services\AI\Providers\AiProviderManager;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;

/**
 * Handlers for LLM-based content generation tools (Phase 3).
 *
 * All handlers route through AiProviderManager (social-media-worker routing),
 * inject tenant brand voice into the prompt, and return structured JSON output.
 * No direct database writes — brand voice reads are tenant-scoped only.
 */
trait HandlesContentGenerationTools
{
    protected function brandVoicePromptFragment(ToolContext $ctx): string
    {
        $profile = TenantBrandProfile::where('tenant_id', $ctx->tenant->id)->first();

        $tone = $profile?->tone ?? 'friendly and authentic';
        $audience = $profile?->target_audience ?? 'general consumers';
        $language = $profile?->preferred_language ?? 'en';
        $avoid = $profile?->avoid_words ?? [];
        $ctas = $profile?->preferred_ctas ?? [];
        $claims = $profile?->approved_product_claims ?? [];
        $formats = $profile?->preferred_content_formats ?? [];

        $lines = [];
        $lines[] = "Tone: {$tone}.";
        $lines[] = "Target audience: {$audience}.";
        $lines[] = "Language: {$language}.";
        if (!empty($avoid)) {
            $lines[] = 'Avoid these words/phrases: ' . implode(', ', $avoid) . '.';
        }
        if (!empty($ctas)) {
            $lines[] = 'Preferred calls to action: ' . implode(', ', $ctas) . '.';
        }
        if (!empty($claims)) {
            $lines[] = 'Approved product claims: ' . implode(', ', $claims) . '.';
        }
        if (!empty($formats)) {
            $lines[] = 'Preferred content formats: ' . implode(', ', $formats) . '.';
        }

        return implode("\n", $lines);
    }

    protected function llmComplete(ToolContext $ctx, string $system, string $user): string
    {
        $provider = app(AiProviderManager::class);

        $request = new AiProviderRequest(
            messages: [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $user],
            ],
            model: null,
            maxTokens: 1200,
            temperature: 0.7,
            tenantId: $ctx->tenant->id,
            featureType: 'instagram-content',
        );

        $response = $provider->completeForWorker('social-media-worker', $request);

        return (string) $response->content;
    }

    protected function productContextString(ToolContext $ctx, ?int $productId): string
    {
        if ($productId === null || $productId <= 0) {
            return '';
        }

        $product = Product::forTenant($ctx->tenant->id)->find($productId);
        if (!$product) {
            return '';
        }

        return "\nProduct being promoted: " . $product->name
            . " — " . ($product->description ?? '')
            . " — Price: " . $product->price . ".";
    }

    protected function createReelScript(ToolContext $ctx, array $args): ToolResult
    {
        $topic = (string) ($args['topic'] ?? '');
        $duration = max(15, min(90, (int) ($args['duration_seconds'] ?? 60)));
        $goal = (string) ($args['goal'] ?? 'engage');
        $productId = isset($args['product_id']) ? (int) $args['product_id'] : null;

        if ($topic === '') {
            return ToolResult::error('EMPTY_TOPIC', 'A topic is required to generate a Reel script.');
        }

        $productContext = $this->productContextString($ctx, $productId);

        $system = 'You are an expert Instagram Reel scriptwriter. Output ONLY valid JSON with keys: hook, script (full narration), beats (array of {start, end, text, visual}), cta, suggested_hashtags. No markdown fences, no extra prose.';
        $user = <<<PROMPT
Create a {$duration}-second Instagram Reel script.

Topic: {$topic}
Goal: {$goal}
Brand voice context:
{$this->brandVoicePromptFragment($ctx)}
{$productContext}

Requirements:
- Hook must grab attention in the first 3 seconds (no greetings, no "in this video").
- One clear call to action at the end.
- Beats timed for a {$duration}-second Reel (hook + 3-5 content beats + CTA).
- Reflect the brand voice tone, audience, and avoided words.
PROMPT;

        try {
            $raw = $this->llmComplete($ctx, $system, $user);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return ToolResult::error('MALFORMED_LLM', 'The model did not return valid JSON.', ['raw' => mb_substr($raw, 0, 500)]);
            }

            return ToolResult::success($decoded, 'Reel script generated.');
        } catch (\Throwable $e) {
            return ToolResult::error('LLM_ERROR', 'Could not generate the Reel script: ' . $e->getMessage());
        }
    }

    protected function optimizeInstagramCaption(ToolContext $ctx, array $args): ToolResult
    {
        $caption = (string) ($args['caption'] ?? '');
        $platform = (string) ($args['platform'] ?? 'instagram');
        $goal = (string) ($args['goal'] ?? 'engagement');
        $productId = isset($args['product_id']) ? (int) $args['product_id'] : null;

        if ($caption === '') {
            return ToolResult::error('EMPTY_CAPTION', 'A caption is required to optimize.');
        }

        $productContext = $this->productContextString($ctx, $productId);

        $system = 'You are an Instagram caption optimization expert. Output ONLY valid JSON with keys: optimized_caption, hashtags (array of strings), cta, changes (array of {before, after, reason}). No markdown fences, no extra prose.';
        $user = <<<PROMPT
Optimize this Instagram caption for {$platform}.

Original caption: {$caption}
Goal: {$goal}
Brand voice context:
{$this->brandVoicePromptFragment($ctx)}
{$productContext}

Requirements:
- Keep under 2,200 characters.
- Strong first line (the "feed window" before "… more").
- One clear call to action.
- Reflect brand voice tone, audience, vocabulary; avoid forbidden words.
- Use approved product claims only if mentioning the product.
- Suggest 3-8 relevant hashtags.
- List specific changes made with before/after/reason.
PROMPT;

        try {
            $raw = $this->llmComplete($ctx, $system, $user);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return ToolResult::error('MALFORMED_LLM', 'The model did not return valid JSON.', ['raw' => mb_substr($raw, 0, 500)]);
            }

            return ToolResult::success($decoded, 'Caption optimized.');
        } catch (\Throwable $e) {
            return ToolResult::error('LLM_ERROR', 'Could not optimize the caption: ' . $e->getMessage());
        }
    }

    protected function createCarouselOutline(ToolContext $ctx, array $args): ToolResult
    {
        $topic = (string) ($args['topic'] ?? '');
        $slideCount = max(2, min(10, (int) ($args['slide_count'] ?? 5)));
        $goal = (string) ($args['goal'] ?? 'educate');

        if ($topic === '') {
            return ToolResult::error('EMPTY_TOPIC', 'A topic is required to plan a carousel.');
        }

        $system = 'You are an Instagram carousel strategist. Output ONLY valid JSON with keys: slides (array of {slide_number, title, body, visual_suggestion}), cta, suggested_hashtags. No markdown fences, no extra prose.';
        $user = <<<PROMPT
Plan an {$slideCount}-slide Instagram carousel.

Topic: {$topic}
Goal: {$goal}
Brand voice context:
{$this->brandVoicePromptFragment($ctx)}

Requirements:
- Slide 1 = hook/stop-the-scroll title.
- Middle slides = one idea per slide, concise body text.
- Last slide = clear CTA.
- Reflect brand voice tone, audience, avoided words.
- 3-8 suggested hashtags.
PROMPT;

        try {
            $raw = $this->llmComplete($ctx, $system, $user);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return ToolResult::error('MALFORMED_LLM', 'The model did not return valid JSON.', ['raw' => mb_substr($raw, 0, 500)]);
            }

            return ToolResult::success($decoded, 'Carousel outline created.');
        } catch (\Throwable $e) {
            return ToolResult::error('LLM_ERROR', 'Could not create the carousel outline: ' . $e->getMessage());
        }
    }

    protected function createStorySequence(ToolContext $ctx, array $args): ToolResult
    {
        $topic = (string) ($args['topic'] ?? '');
        $storyCount = max(2, min(8, (int) ($args['story_count'] ?? 4)));
        $goal = (string) ($args['goal'] ?? 'engage');

        if ($topic === '') {
            return ToolResult::error('EMPTY_TOPIC', 'A topic is required to plan a story sequence.');
        }

        $system = 'You are an Instagram Story strategist. Output ONLY valid JSON with keys: stories (array of {slide_number, text, visual_suggestion, cta, duration_seconds}), suggested_hashtags. No markdown fences, no extra prose.';
        $user = <<<PROMPT
Plan a {$storyCount}-slide Instagram Story sequence.

Topic: {$topic}
Goal: {$goal}
Brand voice context:
{$this->brandVoicePromptFragment($ctx)}

Requirements:
- Each story: short text (under 150 chars), visual suggestion, optional CTA.
- First story hooks, last story drives action.
- Reflect brand voice tone, audience, avoided words.
- Suggested hashtags.
PROMPT;

        try {
            $raw = $this->llmComplete($ctx, $system, $user);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return ToolResult::error('MALFORMED_LLM', 'The model did not return valid JSON.', ['raw' => mb_substr($raw, 0, 500)]);
            }

            return ToolResult::success($decoded, 'Story sequence created.');
        } catch (\Throwable $e) {
            return ToolResult::error('LLM_ERROR', 'Could not create the story sequence: ' . $e->getMessage());
        }
    }

    protected function repurposeContent(ToolContext $ctx, array $args): ToolResult
    {
        $sourceContent = (string) ($args['source_content'] ?? '');
        $sourcePlatform = (string) ($args['source_platform'] ?? 'instagram');
        $targetPlatform = (string) ($args['target_platform'] ?? 'instagram');
        $goal = (string) ($args['goal'] ?? 'engage');

        if ($sourceContent === '') {
            return ToolResult::error('EMPTY_SOURCE', 'Source content is required to repurpose.');
        }

        $system = 'You are a cross-platform content repurposing expert. Output ONLY valid JSON with keys: repurposed_content, adaptation_notes (array), suggested_hashtags, cta. No markdown fences, no extra prose.';
        $user = <<<PROMPT
Repurpose content from {$sourcePlatform} for {$targetPlatform}.

Source content: {$sourceContent}
Goal: {$goal}
Brand voice context:
{$this->brandVoicePromptFragment($ctx)}

Requirements:
- Adapt length, tone, and format for {$targetPlatform}.
- Preserve the core message; do not invent facts.
- Reflect brand voice tone, audience, avoided words.
- Platform-appropriate hashtags and CTA.
- List specific adaptations made.
PROMPT;

        try {
            $raw = $this->llmComplete($ctx, $system, $user);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return ToolResult::error('MALFORMED_LLM', 'The model did not return valid JSON.', ['raw' => mb_substr($raw, 0, 500)]);
            }

            return ToolResult::success($decoded, 'Content repurposed.');
        } catch (\Throwable $e) {
            return ToolResult::error('LLM_ERROR', 'Could not repurpose the content: ' . $e->getMessage());
        }
    }

    protected function auditSocialContent(ToolContext $ctx, array $args): ToolResult
    {
        $socialContentId = (int) ($args['social_content_id'] ?? 0);
        if ($socialContentId <= 0) {
            return ToolResult::error('INVALID_ID', 'A valid social_content_id is required.');
        }

        $post = SocialContent::forTenant($ctx->tenant->id)->find($socialContentId);
        if (!$post) {
            return ToolResult::error('SOCIAL_CONTENT_NOT_FOUND', 'The requested social post does not exist or is not accessible by this tenant.');
        }

        $caption = (string) ($post->caption ?? '');
        $platform = (string) ($post->platform ?? 'instagram');
        $publishedAt = $post->published_at?->toIso8601String() ?? 'unknown';

        $system = 'You are a social content auditor. Output ONLY valid JSON with keys: overall_score (0-100), checks (array of {name, status, detail}), strengths (array), weaknesses (array), recommendations (array), brand_alignment_score (0-100). No markdown fences, no extra prose.';
        $user = <<<PROMPT
Audit this {$platform} post for content quality and brand alignment.

Caption: {$caption}
Published: {$publishedAt}
Brand voice context:
{$this->brandVoicePromptFragment($ctx)}

Requirements:
- Score hook strength, first-line impact, CTA clarity, hashtag use, emoji density, length.
- Score brand alignment against tone, audience, avoided words, approved claims.
- List concrete, actionable recommendations.
- Do not invent engagement metrics.
PROMPT;

        try {
            $raw = $this->llmComplete($ctx, $system, $user);
            $decoded = json_decode($raw, true);
            if (!is_array($decoded)) {
                return ToolResult::error('MALFORMED_LLM', 'The model did not return valid JSON.', ['raw' => mb_substr($raw, 0, 500)]);
            }

            $decoded['social_content_id'] = $socialContentId;
            $decoded['platform'] = $platform;
            $decoded['audited_caption'] = $caption;

            return ToolResult::success($decoded, 'Social content audited.');
        } catch (\Throwable $e) {
            return ToolResult::error('LLM_ERROR', 'Could not audit the social content: ' . $e->getMessage());
        }
    }
}