<?php

namespace App\Services\SocialImport;

use App\Models\Product;
use App\Models\ProductDraft;
use App\Models\SocialContent;
use Illuminate\Support\Collection;

/**
 * DuplicateDetectionService
 *
 * Before a social post is converted into a product draft, GrowthBoost checks
 * for likely duplicates within the SAME tenant:
 *   1. An existing source mapping (this post already produced a product)
 *   2. A draft already created from this post
 *   3. Caption similarity against existing products / drafts
 *   4. Product-name similarity
 *
 * Duplicates are never silently created — the merchant is shown the possible
 * matches and must explicitly choose [Create Anyway].
 */
class DuplicateDetectionService
{
    /** Similarity (0-100) above which a match is considered "likely". */
    protected int $likelyThreshold = 75;

    /** Similarity above which we still surface the match as "possible". */
    protected int $possibleThreshold = 55;

    /**
     * @return array{has_duplicates: bool, matches: Collection}
     */
    public function check(SocialContent $socialContent): array
    {
        $matches = collect();

        // 1. Existing source mapping — this post already produced a product.
        if ($socialContent->isConverted()) {
            $matches->push($this->formatMatch(
                'source_mapping',
                100,
                $socialContent->product_id,
                null,
                $socialContent->product?->name,
                'This post has already been converted into a product.'
            ));
        }

        // 2. A draft already exists for this post.
        $existingDraft = ProductDraft::where('tenant_id', $socialContent->tenant_id)
            ->where('social_content_id', $socialContent->id)
            ->whereIn('status', [ProductDraft::STATUS_DRAFT, ProductDraft::STATUS_REVIEW, ProductDraft::STATUS_APPROVED])
            ->first();

        if ($existingDraft) {
            $matches->push($this->formatMatch(
                'draft_exists',
                100,
                $existingDraft->product_id,
                $existingDraft->id,
                $existingDraft->name,
                'A product draft was already generated from this post.'
            ));
        }

        // 3/4. Caption + name similarity against tenant products & drafts.
        $text = trim(($socialContent->caption ?? '') . ' ' . ($socialContent->description ?? ''));

        if (mb_strlen($text) >= 8) {
            $products = Product::where('tenant_id', $socialContent->tenant_id)
                ->limit(200)
                ->get(['id', 'name']);

            foreach ($products as $product) {
                $similarity = $this->similarity($text, $product->name);
                if ($similarity >= $this->possibleThreshold) {
                    $matches->push($this->formatMatch(
                        'similar_product',
                        $similarity,
                        $product->id,
                        null,
                        $product->name,
                        'A similar product already exists in your catalog.'
                    ));
                }
            }

            $drafts = ProductDraft::where('tenant_id', $socialContent->tenant_id)
                ->whereIn('status', [ProductDraft::STATUS_DRAFT, ProductDraft::STATUS_REVIEW])
                ->limit(200)
                ->get(['id', 'name', 'product_id']);

            foreach ($drafts as $draft) {
                if ($draft->social_content_id === $socialContent->id) {
                    continue; // handled by exact draft check above
                }

                $similarity = $this->similarity($text, $draft->name ?? '');
                if ($similarity >= $this->possibleThreshold) {
                    $matches->push($this->formatMatch(
                        'similar_draft',
                        $similarity,
                        $draft->product_id,
                        $draft->id,
                        $draft->name,
                        'A similar product draft is awaiting review.'
                    ));
                }
            }
        }

        // De-duplicate by type+target and sort strongest first.
        $matches = $matches
            ->unique(fn ($m) => $m['type'] . ':' . ($m['product_id'] ?? '') . ':' . ($m['draft_id'] ?? ''))
            ->sortByDesc('similarity')
            ->values();

        return [
            'has_duplicates' => $matches->contains(fn ($m) => $m['similarity'] >= $this->likelyThreshold),
            'matches' => $matches,
        ];
    }

    protected function formatMatch(string $type, float $similarity, ?int $productId, ?int $draftId, ?string $label, string $reason): array
    {
        return [
            'type' => $type,
            'similarity' => round($similarity),
            'product_id' => $productId,
            'draft_id' => $draftId,
            'label' => $label,
            'reason' => $reason,
        ];
    }

    /**
     * Normalized similarity between the post text and a candidate name.
     * Combines similar_text() with token overlap so short names don't skew.
     */
    protected function similarity(string $postText, string $candidateName): float
    {
        $candidateName = trim((string) $candidateName);

        if ($candidateName === '') {
            return 0.0;
        }

        similar_text(mb_strtolower($postText), mb_strtolower($candidateName), $percent);

        // Token overlap bonus: how many candidate words appear in the post text.
        $tokens = preg_split('/[^a-z0-9]+/i', mb_strtolower($candidateName), -1, PREG_SPLIT_NO_EMPTY);
        $tokens = array_filter($tokens, fn ($t) => mb_strlen($t) > 2);

        $overlap = 0;
        if (!empty($tokens)) {
            foreach ($tokens as $token) {
                if (mb_stripos($postText, $token) !== false) {
                    $overlap++;
                }
            }
            $overlapPercent = ($overlap / count($tokens)) * 100;
            $percent = max($percent, $overlapPercent * 0.9);
        }

        return min(100.0, (float) $percent);
    }
}