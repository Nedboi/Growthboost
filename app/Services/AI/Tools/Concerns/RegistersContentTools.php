<?php

namespace App\Services\AI\Tools\Concerns;

use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolPermission;
use App\Services\AI\Tools\ToolRisk;

/**
 * Registers the donor-parity content-analysis AI tools.
 *
 * All five tools are read-only text analysis (hook scoring, caption linting,
 * AI-detection scoring, caption humanizing and beat segmentation). They never
 * write to the database or call an external API, so they carry the READ risk
 * class and require the READ_SOCIAL permission.
 */
trait RegistersContentTools
{
    protected function registerContentTools(): void
    {
        $this->register('score_hook', 'Score an Instagram hook across length, specificity, stakes, frontloading and direct address, plus an overall verdict. Read-only text analysis.', 'content',
            ['type' => 'object', 'required' => ['text'], 'properties' => [
                'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->scoreHook($c, $a));

        $this->register('lint_caption', 'Lint an Instagram caption: visible-feed-window render, character/limit, first-line, concrete-hook, hashtag, tag-placement, link, one-ask and emoji checks. Read-only text analysis.', 'content',
            ['type' => 'object', 'required' => ['text'], 'properties' => [
                'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
                'cut' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 10000],
                'keywords' => ['type' => 'array', 'items' => ['type' => 'string']],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->lintCaption($c, $a));

        $this->register('detect_ai_text', 'Score how machine-written a draft looks across burstiness, specificity, slop density, typographic fingerprint and voice. Read-only text analysis.', 'content',
            ['type' => 'object', 'required' => ['text'], 'properties' => [
                'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->detectAiText($c, $a));

        $this->register('humanize_caption', 'Strip the machine fingerprint from a caption: invisible characters, typographic marks and slop-lexicon replacements. Read-only text analysis.', 'content',
            ['type' => 'object', 'required' => ['text'], 'properties' => [
                'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->humanizeCaption($c, $a));

        $this->register('segment_beat_script', 'Time a Reel script into beats at a words-per-minute rate, with hook/beat/abstract-run/target-length flags and notes. Read-only text analysis.', 'content',
            ['type' => 'object', 'required' => ['text'], 'properties' => [
                'text' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 20000],
                'wpm' => ['type' => 'number', 'minimum' => 50, 'maximum' => 300],
                'target' => ['type' => 'number', 'minimum' => 10, 'maximum' => 600],
            ]],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->segmentBeatScript($c, $a));

        $this->register('get_tenant_brand_voice', 'Get the calling tenant\'s brand voice profile (tone, audience, CTAs, approved claims, formats). Read-only, tenant-scoped.', 'content',
            ['type' => 'object', 'properties' => []],
            ToolPermission::READ_SOCIAL, ToolRisk::READ,
            fn (ToolContext $c, array $a) => $this->getTenantBrandVoice($c));

        $this->register('update_tenant_brand_voice', 'Update the calling tenant\'s brand voice profile. Only provided fields are changed. Tenant-isolated write.', 'content',
            ['type' => 'object', 'properties' => [
                'brand_name' => ['type' => 'string', 'maxLength' => 200],
                'tagline' => ['type' => 'string', 'maxLength' => 300],
                'about_business' => ['type' => 'string', 'maxLength' => 2000],
                'target_audience' => ['type' => 'string', 'maxLength' => 1000],
                'preferred_language' => ['type' => 'string', 'maxLength' => 10],
                'regional_expressions' => ['type' => 'string', 'maxLength' => 1000],
                'tone' => ['type' => 'string', 'maxLength' => 50],
                'vocabulary' => ['type' => 'array', 'items' => ['type' => 'string']],
                'avoid_words' => ['type' => 'array', 'items' => ['type' => 'string']],
                'preferred_ctas' => ['type' => 'array', 'items' => ['type' => 'string']],
                'approved_product_claims' => ['type' => 'array', 'items' => ['type' => 'string']],
                'preferred_content_formats' => ['type' => 'array', 'items' => ['type' => 'string']],
                'platform_formatting' => ['type' => 'object'],
            ]],
            ToolPermission::WRITE_SOCIAL_DRAFT, ToolRisk::LOW_RISK_WRITE,
            fn (ToolContext $c, array $a) => $this->updateTenantBrandVoice($c, $a));
    }
}
