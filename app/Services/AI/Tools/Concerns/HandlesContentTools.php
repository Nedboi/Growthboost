<?php

namespace App\Services\AI\Tools\Concerns;

use App\Models\TenantBrandProfile;
use App\Models\Product;
use App\Services\AI\Providers\AiProviderManager;
use App\Services\AI\Content\BeatSegmenter;
use App\Services\AI\Content\CaptionHumanizer;
use App\Services\AI\Content\CaptionLinter;
use App\Services\AI\Content\DetectScorer;
use App\Services\AI\Content\HookScorer;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;
use App\Contracts\AI\AiProviderRequest;

/**
 * Handlers for the donor-parity content-analysis AI tools.
 *
 * Every handler is a pure, tenant-scoped read over caller-supplied text: it
 * instantiates the matching content service, runs it, and returns the service
 * result inside the normalized ToolResult envelope. No database access and no
 * external calls happen here.
 */
trait HandlesContentTools
{
    protected function scoreHook(ToolContext $ctx, array $args): ToolResult
    {
        $text = (string) ($args['text'] ?? '');
        if ($text === '') {
            return ToolResult::error('EMPTY_TEXT', 'The text argument is required.');
        }

        return ToolResult::success((new HookScorer())->score($text), 'Hook scored.');
    }

    protected function lintCaption(ToolContext $ctx, array $args): ToolResult
    {
        $text = (string) ($args['text'] ?? '');
        if ($text === '') {
            return ToolResult::error('EMPTY_TEXT', 'The text argument is required.');
        }

        $cut = isset($args['cut']) ? (int) $args['cut'] : CaptionLinter::TRUNCATE;
        $keywords = isset($args['keywords']) && is_array($args['keywords']) ? $args['keywords'] : [];

        return ToolResult::success((new CaptionLinter())->analyse($text, $cut, $keywords), 'Caption linted.');
    }

    protected function detectAiText(ToolContext $ctx, array $args): ToolResult
    {
        $text = (string) ($args['text'] ?? '');
        if ($text === '') {
            return ToolResult::error('EMPTY_TEXT', 'The text argument is required.');
        }

        return ToolResult::success(DetectScorer::withDefaultLexicon()->score($text), 'Text scanned.');
    }

    protected function humanizeCaption(ToolContext $ctx, array $args): ToolResult
    {
        $text = (string) ($args['text'] ?? '');
        if ($text === '') {
            return ToolResult::error('EMPTY_TEXT', 'The text argument is required.');
        }

        return ToolResult::success(CaptionHumanizer::withDefaultLexicon()->humanize($text), 'Caption humanized.');
    }

    protected function segmentBeatScript(ToolContext $ctx, array $args): ToolResult
    {
        $text = (string) ($args['text'] ?? '');
        if ($text === '') {
            return ToolResult::error('EMPTY_TEXT', 'The text argument is required.');
        }

        $wpm = isset($args['wpm']) ? (float) $args['wpm'] : 165.0;
        $target = isset($args['target']) ? (float) $args['target'] : null;

        $result = (new BeatSegmenter())->analyse($text, $wpm, $target);
        if ($result === null) {
            return ToolResult::error('EMPTY_SCRIPT', 'The script contained no usable lines.');
        }

        return ToolResult::success($result, 'Script segmented into beats.');
    }

    /**
     * Get the calling tenant's brand voice profile.
     * Returns the stored brand settings or an empty profile when none exists.
     * Never returns another tenant's data.
     */
    protected function getTenantBrandVoice(ToolContext $ctx): ToolResult
    {
        $profile = TenantBrandProfile::where('tenant_id', $ctx->tenant->id)->first();

        return ToolResult::success([
            'has_profile' => (bool) $profile,
            'profile' => $profile ? [
                'brand_name' => $profile->brand_name,
                'tagline' => $profile->tagline,
                'about_business' => $profile->about_business,
                'target_audience' => $profile->target_audience,
                'preferred_language' => $profile->preferred_language,
                'regional_expressions' => $profile->regional_expressions,
                'tone' => $profile->tone,
                'vocabulary' => $profile->vocabulary,
                'avoid_words' => $profile->avoid_words,
                'preferred_ctas' => $profile->preferred_ctas,
                'approved_product_claims' => $profile->approved_product_claims,
                'preferred_content_formats' => $profile->preferred_content_formats,
                'platform_formatting' => $profile->platform_formatting,
            ] : null,
        ], 'Brand voice profile retrieved.');
    }

    /**
     * Update the calling tenant's brand voice profile.
     * Only fields explicitly present in the request are changed.
     * Tenant isolation: writes only to $ctx->tenant->id.
     */
    protected function updateTenantBrandVoice(ToolContext $ctx, array $args): ToolResult
    {
        $allowed = [
            'brand_name', 'tagline', 'about_business', 'target_audience',
            'preferred_language', 'regional_expressions', 'tone',
            'vocabulary', 'avoid_words', 'preferred_ctas',
            'approved_product_claims', 'preferred_content_formats',
            'platform_formatting',
        ];

        $input = [];
        foreach ($allowed as $field) {
            if (array_key_exists($field, $args)) {
                $input[$field] = $args[$field];
            }
        }

        if ($input === []) {
            return ToolResult::error('NO_FIELDS', 'At least one brand voice field must be provided.');
        }

        $profile = TenantBrandProfile::firstOrCreate(
            ['tenant_id' => $ctx->tenant->id],
            ['tenant_id' => $ctx->tenant->id]
        );

        $profile->fill($input);
        $profile->save();

        return ToolResult::success([
            'tenant_id' => $ctx->tenant->id,
            'updated_fields' => array_keys($input),
        ], 'Brand voice profile updated.');
    }
}
