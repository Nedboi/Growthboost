<?php

namespace App\Workers\AI;

use App\Events\AI\SocialProductDraftCreated;
use App\Jobs\SocialProductPublishJob;
use App\Models\MerchantPreferences;
use App\Models\ProductDraft;
use App\Models\SocialContent;
use App\Models\SocialProductImport;
use App\Models\Tenant;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AnalyticsService;
use App\Services\SocialImport\SocialMediaService;
use App\Services\SocialImport\SocialSeoService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SocialProductExtractionWorker extends AiWorker
{
    protected string $name = 'Social Product Extraction Worker';
    protected string $type = 'social-extraction-worker';

    protected int $maxRetries = 3;
    protected int $timeout = 300;

    protected function execute($event): mixed
    {
        $tenant = $event->tenant;
        $socialContentId = $event->payload['product_draft_id'] ?? $event->payload['social_content_id'] ?? null;
        
        if (!$socialContentId) {
            return ['status' => 'error', 'message' => 'Missing social content identifier'];
        }

        $socialContent = SocialContent::where('id', $socialContentId)
            ->where('tenant_id', $tenant->id)
            ->first();

        if (!$socialContent) {
            return ['status' => 'error', 'message' => 'Social content not found'];
        }

        if ($socialContent->product_id) {
            return ['status' => 'error', 'message' => 'Social content already has associated product'];
        }

        // NEVER invent price/stock/SKU/variant/brand/availability: anything not
        // present or reliably inferable stays null (currency included — there
        // is no 'USD' default). Sizes/colors carry confidence scores; the
        // merchant confirms everything on the review screen.
        $extractedData = $this->extractProductData($socialContent);

        // Media handling per platform permissions.
        $mediaService = app(SocialMediaService::class);
        $mediaResult = $mediaService->importMedia($socialContent);
        $mediaSource = match ($mediaResult['status']) {
            SocialContent::MEDIA_IMPORTED => ProductDraft::MEDIA_IMPORTED,
            SocialContent::MEDIA_NEEDS_UPLOAD => ProductDraft::MEDIA_NEEDS_UPLOAD,
            default => ProductDraft::MEDIA_REFERENCE,
        };

        if ($mediaResult['status'] === SocialContent::MEDIA_IMPORTED && !empty($mediaResult['url'])) {
            // Video frame extraction ("Extract product images") yields multiple
            // candidate frames; offer them all for merchant review.
            if (!empty($mediaResult['frames'])) {
                $extractedData['images'] = array_values(array_slice($mediaResult['frames'], 0, 4));
            } else {
                $extractedData['images'] = [$mediaResult['url']];
            }
        } elseif ($socialContent->post_type === 'video') {
            // Video source: keep as reference; merchant may use video as product media.
            $extractedData['images'] = array_values(array_filter([
                $socialContent->thumbnail_url ?: $socialContent->media_url,
            ]));
        }

        // Video field: only the post's own video URL is ever stored (detected,
        // never invented). Thumbnails/frames stay in images.
        $videoUrl = $socialContent->post_type === 'video'
            ? ($socialContent->media_url ?: null)
            : null;
        $extractedData['video'] = $videoUrl;
        $confidenceScores = $extractedData['confidence_scores'] ?? [];
        $confidenceScores['video'] = $videoUrl ? 85 : 0;
        $extractedData['confidence_scores'] = $confidenceScores;

        // Temporary placeholder so SEO service can read name/category/brand.
        $draftInstance = new ProductDraft(array_merge($extractedData, ['tenant_id' => $tenant->id]));
        $seo = app(SocialSeoService::class)->optimize($draftInstance, $socialContent);
        $extractedData['keywords'] = array_values(array_unique(array_merge(
            (array) ($seo['keywords'] ?? []),
            (array) ($extractedData['keywords'] ?? [])
        )));

        $platformLabel = ucfirst($socialContent->platform);
        $aiExplanation = sprintf(
            'GrowthBoost found this product in your %s post and converted it into a product draft. ' .
            'Fields marked "detected" came directly from your post content; fields marked "inferred" or ' .
            '"missing" need your confirmation before publishing.',
            $platformLabel
        );

        $productDraft = ProductDraft::updateOrCreate(
            ['social_content_id' => $socialContent->id, 'tenant_id' => $tenant->id],
            [
                'name' => $extractedData['name'] ?? null,
                'slug' => $seo['slug'] ?? ($extractedData['slug'] ?? null),
                'description' => $extractedData['description'] ?? null,
                'short_description' => $extractedData['short_description'] ?? null,
                'category' => $extractedData['category'] ?? null,
                'subcategory' => $extractedData['subcategory'] ?? null,
                'brand' => $extractedData['brand'] ?? null,
                'price' => $extractedData['price'] ?? null,
                'regular_price' => $extractedData['price'] ?? null,
                'currency' => $extractedData['currency'] ?? null,
                'sku' => $extractedData['sku'] ?? null,
                'stock' => $extractedData['stock'] ?? null,
                'images' => $extractedData['images'] ?? [],
                'video' => $extractedData['video'] ?? null,
                'variants' => $extractedData['variants'] ?? [],
                'tags' => $extractedData['tags'] ?? [],
                'attributes' => $extractedData['attributes'] ?? [],
                'sizes' => $extractedData['sizes'] ?? [],
                'colors' => $extractedData['colors'] ?? [],
                'keywords' => $extractedData['keywords'],
                'hashtags' => $extractedData['hashtags'] ?? [],
                'seo_title' => $seo['seo_title'] ?? null,
                'seo_description' => $seo['seo_description'] ?? null,
                'alt_text' => $seo['alt_text'] ?? null,
                'ai_explanation' => $aiExplanation,
                'media_source' => $mediaSource,
                'confidence_scores' => $extractedData['confidence_scores'] ?? [],
                'extraction_source' => 'social_post',
                'status' => ProductDraft::STATUS_DRAFT,
                'product_type' => $extractedData['product_type'] ?? 'generic',
            ]
        );

        // Queue lifecycle: READY_FOR_REVIEW.
        $socialContent->update(['conversion_status' => SocialContent::CONVERSION_READY_FOR_REVIEW]);
        SocialProductImport::where('tenant_id', $tenant->id)
            ->where('social_content_id', $socialContent->id)
            ->whereNotIn('status', [SocialProductImport::STATUS_PUBLISHED])
            ->update(['status' => SocialProductImport::STATUS_READY_FOR_REVIEW]);

        SocialProductDraftCreated::dispatch(
            $tenant,
            (string) $productDraft->id,
            (string) $socialContent->id,
            $extractedData,
            $extractedData['confidence_scores'] ?? []
        );

        // SLE bookkeeping: SOCIAL_PRODUCT_DRAFT_CREATED activity.
        try {
            app(ServiceLevelEngine::class)->trackActivity($tenant, 'social_product_draft_created', $this->type, [
                'activity_id' => (string) $productDraft->id,
                'status' => 'completed',
            ]);
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('SLE tracking failed for draft creation', ['error' => $e->getMessage()]);
        }

        try {
            app(AnalyticsService::class)->recordEvent(
                (int) $tenant->id,
                'social_product_draft_created',
                1,
                $socialContent->platform,
                null,
                $productDraft->id,
                'product_draft'
            );
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('Analytics failed for draft creation', ['error' => $e->getMessage()]);
        }

        // Review gate: the merchant reviews the draft before publication
        // UNLESS their explicit automation settings permit auto-publication.
        // Default (no prefs / disabled) always stops at human review.
        $this->maybeAutoPublish($tenant, $productDraft);

        return [
            'status' => 'success',
            'product_draft_id' => $productDraft->id,
            'confidence_score' => $productDraft->confidence_level,
            'missing_fields' => $productDraft->missing_fields,
            'field_states' => $productDraft->field_states,
            'media_source' => $mediaSource,
        ];
    }

    /**
     * Auto-publication gate. Fires ONLY when ALL hold:
     *  - the merchant explicitly enabled auto-publish in their preferences,
     *  - the draft is complete (name/description/price/currency/category
     *    all present — currency included, never defaulted),
     *  - name AND price were detected at high confidence, never inferred
     *    (identity + money are the dangerous inventions; keyword-based
     *    category only needs to be present, the merchant can recategorize).
     *
     * Anything less stays in human review. The publish itself goes through
     * the normal queued SocialProductPublishJob (with the merchant's
     * configured delay), so the required-field gate re-checks at publish.
     */
    protected function maybeAutoPublish(Tenant $tenant, ProductDraft $productDraft): void
    {
        try {
            $prefs = MerchantPreferences::where('tenant_id', $tenant->id)->first();

            if (!$prefs || !$prefs->auto_publish_enabled) {
                return;
            }

            $productDraft->refresh();

            if (!$productDraft->isComplete()) {
                return;
            }

            foreach (['name', 'price'] as $core) {
                $state = $productDraft->field_states[$core]['state'] ?? 'missing';
                if ($state !== 'detected') {
                    return;
                }
            }

            $delayHours = max(0, (int) ($prefs->auto_publish_delay_hours ?? 0));

            if ($delayHours > 0) {
                SocialProductPublishJob::dispatch($tenant, $productDraft->id)
                    ->delay(now()->addHours($delayHours));
            } else {
                SocialProductPublishJob::dispatch($tenant, $productDraft->id);
            }

            SocialProductImport::where('tenant_id', $tenant->id)
                ->where('social_content_id', $productDraft->social_content_id)
                ->update(['status' => SocialProductImport::STATUS_PROCESSING]);

            Log::channel('ai')->info('Social draft auto-publish queued by merchant preference', [
                'tenant_id' => $tenant->id,
                'draft_id' => $productDraft->id,
                'delay_hours' => $delayHours,
            ]);
        } catch (\Throwable $e) {
            // Auto-publish must never break extraction — draft stays reviewable.
            Log::channel('ai')->warning('Auto-publish gate failed; draft left in review', [
                'tenant_id' => $tenant->id,
                'draft_id' => $productDraft->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    protected function extractProductData(SocialContent $socialContent): array
    {
        $caption = $socialContent->caption ?? '';
        $description = $socialContent->description ?? '';
        $mediaUrl = $socialContent->media_url ?? '';
        $metadata = $socialContent->metadata ?? [];

        $productData = [];
        $confidenceScores = [];

        $productData['name'] = $this->extractProductName($caption, $confidenceScores);
        $productData['description'] = $this->extractDescription($caption, $description, $confidenceScores);
        $productData['price'] = $this->extractPrice($caption, $confidenceScores);
        $productData['currency'] = $this->extractCurrency($caption, $confidenceScores);
        $productData['category'] = $this->extractCategory($caption, $confidenceScores);
        $productData['brand'] = $this->extractBrand($caption, $confidenceScores);
        $productData['sku'] = $this->extractSku($caption, $confidenceScores);
        $productData['images'] = $mediaUrl ? [$mediaUrl] : [];
        $productData['sizes'] = $this->extractSizes($caption, $confidenceScores);
        $productData['colors'] = $this->extractColors($caption, $confidenceScores);
        $productData['keywords'] = $this->extractKeywords($caption);
        $productData['hashtags'] = $this->extractHashtags($caption);
        $productData['attributes'] = $this->extractAttributes($caption);
        $productData['confidence_scores'] = $confidenceScores;

        // Variants are NEVER invented: only built from explicitly detected
        // facets (sizes/colors), flagged inferred, and left empty otherwise.
        $productData['variants'] = $this->buildVariants(
            $productData['sizes'],
            $productData['colors'],
            $confidenceScores
        );

        $productData['slug'] = $productData['name'] 
            ? Str::slug($productData['name']) 
            : null;

        $productData['short_description'] = Str::limit(strip_tags($productData['description'] ?? $caption), 200);

        return $productData;
    }

    protected function extractProductName(string $text, array &$confidence): ?string
    {
        $patterns = [
            '/\b((?:[A-Z][a-zA-Z]+\s+){1,3}(?:Air\s?Max|Pro(?:\s?Max)?|Lite|Series|Edition|Kick|Force|Dunk|One)(?:\s?\d{1,4})?)\b/i',
            '/\b((?:[A-Z][a-zA-Z]+\s+){1,3}(?:Shoes|Sneakers|Jacket|Jeans|T-?Shirt|Dress|Bag|Watch|Camera|Headphones|Earbuds|Phone|Laptop|Tablet|Console))\b/i',
            '/Product:\s*([^\n\r]+)/i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                // An explicit pattern match IS a detection (>= 80), so the
                // review gate can rely on it. Length only tunes within that.
                $confidence['name'] = min(95, 80 + strlen($matches[1]) / 20);
                return trim($matches[1]);
            }
        }

        // Fallback only for short, product-like captions. Long marketing
        // captions must NOT produce an invented product name — name stays
        // null and is flagged "Needs confirmation" instead.
        if (strlen($text) <= 60) {
            $words = preg_split('/[\s,]+/', trim($text), 10);
            if (count($words) >= 2) {
                $firstLine = trim($words[0] . ' ' . ($words[1] ?? ''));
                if (strlen($firstLine) > 3) {
                    $confidence['name'] = 55;
                    return $firstLine;
                }
            }
        }

        $confidence['name'] = 0;
        return null;
    }

    protected function extractDescription(string $caption, string $description, array &$confidence): ?string
    {
        if (!empty($description) && strlen($description) > 10) {
            $cleanDesc = strip_tags($description);
            $confidence['description'] = min(90, 75 + strlen($cleanDesc) / 100);
            return $cleanDesc;
        }

        if (!empty($caption)) {
            $desc = strip_tags($caption);
            if (strlen($desc) > 30) {
                $confidence['description'] = min(85, 65 + strlen($desc) / 100);
                return $desc;
            }
        }

        $confidence['description'] = 0;
        return null;
    }

    protected function extractPrice(string $text, array &$confidence): ?float
    {
        $patterns = [
            '/[\$₦€£¥]\s*(\d{1,3}(?:[,.]\d{3})*(?:\.\d{2})?)/u',
            '/price[:\s]*[\$₦€£¥]?\s*(\d{1,3}(?:[,.]\d{3})*(?:\.\d{2})?)/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches)) {
                $priceStr = preg_replace('/[^\d\.]/', '', $matches[1]);
                if (is_numeric($priceStr)) {
                    $confidence['price'] = 85;
                    return (float) $priceStr;
                }
            }
        }

        $confidence['price'] = 0;
        return null;
    }

    protected function extractCurrency(string $text, array &$confidence): ?string
    {
        if (preg_match('/[\$₦€£¥]/', $text, $matches)) {
            $currency = match ($matches[0]) {
                '$' => 'USD',
                '₦' => 'NGN',
                '€' => 'EUR',
                '£' => 'GBP',
                '¥' => 'JPY',
                default => 'USD',
            };
            $confidence['currency'] = 90;
            return $currency;
        }

        // Explicit 3-letter ISO codes (USD, NGN, EUR, ...) are reliable too.
        if (preg_match('/\b(USD|NGN|EUR|GBP|JPY|CAD|GHS|KES|ZAR|INR)\b/i', $text, $matches)) {
            $confidence['currency'] = 90;
            return strtoupper($matches[1]);
        }

        // No symbol, ISO code, or explicit currency word: unknown stays NULL
        // (no 'USD' default — currency is a merchant-confirmed fact and is
        // flagged "Needs confirmation" on the review screen).
        $confidence['currency'] = 0;
        return null;
    }

    protected function extractCategory(string $text, array &$confidence): ?string
    {
        $categories = ['shoes', 'sneakers', 'clothing', 'electronics', 'accessories', 'bags', 'watches', 'jewelry', 'home', 'beauty'];
        
        $textLower = strtolower($text);
        foreach ($categories as $category) {
            // Word-boundary match only: "homemade" must not imply "home".
            if (preg_match('/\\b' . preg_quote($category, '/') . '\\b/', $textLower)) {
                $confidence['category'] = 75;
                return $category;
            }
        }

        $confidence['category'] = 0;
        return null;
    }

    protected function extractBrand(string $text, array &$confidence): ?string
    {
        $brands = ['Nike', 'Adidas', 'Puma', 'Reebok', 'Under Armour', 'New Balance', 'Converse', 'Vans', 
                   'Apple', 'Samsung', 'Sony', 'Dell', 'HP', 'Microsoft', 'Google',
                   'Gucci', 'Prada', 'Louis Vuitton', 'Chanel', 'Dior', 
                   'Rolex', 'Omega', 'Cartier', 'Tiffany', 'Ray-Ban'];
        
        foreach ($brands as $brand) {
            // Word-boundary match only: "pineapple" must not imply "Apple".
            if (preg_match('/\\b' . preg_quote($brand, '/') . '\\b/i', $text)) {
                $confidence['brand'] = 95;
                return $brand;
            }
        }

        $confidence['brand'] = 0;
        return null;
    }

    protected function extractSku(string $text, array &$confidence): ?string
    {
        if (preg_match('/SKU[:\s]*([A-Z0-9\-]{3,20})/i', $text, $matches)) {
            $confidence['sku'] = 90;
            return $matches[1];
        }

        // Bare alphanumeric codes are NOT SKUs on their own (they collide
        // with model numbers, years, prices). SKU stays null unless labeled.
        $confidence['sku'] = 0;
        return null;
    }

    protected function extractSizes(string $text, array &$confidence): array
    {
        // Sizes are ONLY extracted when explicitly labeled ("Size 42",
        // "Sizes: S, M, L"). Bare numbers (model numbers like "270", prices,
        // years, quantities) must never become sizes — inventing variants is
        // forbidden.
        $foundSizes = [];

        if (preg_match_all(
            '/\bsizes?\s*[:\-]?\s*([A-Z0-9]+(?:[\s,\/]+[A-Z0-9]+)*)/i',
            $text,
            $matches
        )) {
            foreach ($matches[1] as $group) {
                foreach (preg_split('/[\s,\/]+/', (string) $group) as $token) {
                    $token = strtoupper(trim((string) $token));
                    if ($token !== '' && preg_match('/^(?:XXXL|XXL|XL|XS|S|M|L|ONE-?SIZE|\d{1,2}(?:\.\d)?)$/', $token)) {
                        $foundSizes[] = $token;
                    }
                }
            }
        }

        $sizes = array_values(array_unique($foundSizes));
        $confidence['sizes'] = empty($sizes) ? 0 : 70;

        return $sizes;
    }

    protected function extractColors(string $text, array &$confidence): array
    {
        $colors = ['black', 'white', 'red', 'blue', 'green', 'yellow', 'orange', 'pink', 'purple', 
                   'brown', 'beige', 'gray', 'grey', 'navy', 'olive', 'maroon', 'teal', 'coral',
                   'gold', 'silver', 'bronze', 'rose', 'mint', 'tan', 'khaki'];
        
        $foundColors = [];
        $textLower = strtolower($text);
        foreach ($colors as $color) {
            // Word-boundary match only: "delivered" must not imply "red".
            if (preg_match('/\\b' . preg_quote($color, '/') . '\\b/', $textLower)) {
                $foundColors[] = ucfirst($color);
            }
        }

        $confidence['colors'] = empty($foundColors) ? 0 : 70;
        return array_unique($foundColors);
    }

    protected function extractKeywords(string $text): array
    {
        $stopWords = ['the', 'a', 'an', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'could', 'should', 'may', 'might', 'must', 'can', 'need', 'dare', 'ought', 'used', 'to', 'of', 'in', 'for', 'on', 'with', 'at', 'by', 'from', 'as', 'into', 'through', 'during', 'before', 'after', 'above', 'below', 'between', 'under', 'again', 'further', 'then', 'once', 'here', 'there', 'when', 'where', 'why', 'how', 'all', 'each', 'few', 'more', 'most', 'other', 'some', 'such', 'no', 'nor', 'not', 'only', 'own', 'same', 'so', 'than', 'too', 'very', 's', 't', 'can', 'will', 'just', 'don', 'should', 'now', 'was', 'but', 'get', 'go', 'make', 'may', 'part'];
        
        $words = preg_split('/[^a-zA-Z0-9]+/', strtolower($text));
        $keywords = [];
        
        foreach ($words as $word) {
            if (strlen($word) > 2 && !in_array($word, $stopWords)) {
                $keywords[] = $word;
            }
        }

        return array_unique(array_slice($keywords, 0, 20));
    }

    protected function extractHashtags(string $text): array
    {
        preg_match_all('/#([a-zA-Z0-9_]+)/', $text, $matches);
        return array_unique($matches[1]);
    }

    protected function extractAttributes(string $text): array
    {
        $attributes = [];
        
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:cm|mm|inch|in|ft|foot|meter|m|kg|lb|oz|g)\b/i', $text, $matches)) {
            $attributes[] = ['key' => 'size', 'value' => $matches[0]];
        }
        
        if (preg_match('/\b(color|colour)[:\s]+(\w+)/i', $text, $matches)) {
            $attributes[] = ['key' => 'color', 'value' => $matches[2]];
        }

        return $attributes;
    }

    /**
     * Build variant rows ONLY from explicitly detected facets.
     * Every generated variant is flagged inferred (confidence 50) so the
     * merchant confirms it — variant combinations themselves are never
     * stated in the post, only the individual facets are.
     */
    protected function buildVariants(array $sizes, array $colors, array &$confidence): array
    {
        $variants = [];

        if (!empty($sizes) && !empty($colors)) {
            foreach ($sizes as $size) {
                foreach ($colors as $color) {
                    $variants[] = [
                        'sku' => null,
                        'size' => $size,
                        'color' => $color,
                        'price' => null,
                        'stock' => null,
                        'inferred' => true,
                    ];
                }
            }
        } elseif (!empty($sizes)) {
            foreach ($sizes as $size) {
                $variants[] = [
                    'sku' => null,
                    'size' => $size,
                    'price' => null,
                    'stock' => null,
                    'inferred' => true,
                ];
            }
        } elseif (!empty($colors)) {
            foreach ($colors as $color) {
                $variants[] = [
                    'sku' => null,
                    'color' => $color,
                    'price' => null,
                    'stock' => null,
                    'inferred' => true,
                ];
            }
        }

        $confidence['variants'] = empty($variants) ? 0 : 50;

        return $variants;
    }
}