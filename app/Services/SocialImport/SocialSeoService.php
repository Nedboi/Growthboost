<?php

namespace App\Services\SocialImport;

use App\Models\ProductDraft;
use App\Models\SocialContent;
use Illuminate\Support\Str;

/**
 * SocialSeoService
 *
 * Derives SEO metadata (title, meta description, slug, keywords, alt text)
 * from the MERCHANT'S OWN social content. GrowthBoost does not invent a new
 * product story — it structures and optimizes what the merchant already
 * wrote (GrowthBoost core positioning).
 */
class SocialSeoService
{
    public function optimize(ProductDraft $draft, SocialContent $socialContent): array
    {
        $name = trim((string) $draft->name);
        $brand = trim((string) $draft->brand);
        $category = trim((string) $draft->category);
        $sourceText = trim(($socialContent->caption ?? '') . ' ' . ($socialContent->description ?? ''));

        // SEO title: "<Name> — <Category/Brand qualifier>" built only from detected data.
        $qualifier = $category ?: $brand ?: 'Shop Now';
        $seoTitle = Str::limit($name ? "{$name} — {$qualifier}" : $sourceText, 60);

        // Meta description: first meaningful sentence(s) of the merchant's own copy.
        $metaDescription = $this->firstSentences($sourceText ?: (string) $draft->description, 155);

        // Keywords: merchant hashtags + extracted keywords + brand/category.
        $keywords = array_values(array_unique(array_filter(array_merge(
            array_map(fn ($h) => ltrim((string) $h, '#'), (array) $draft->hashtags),
            (array) $draft->keywords,
            array_filter([$brand, $category])
        ), fn ($k) => mb_strlen(trim((string) $k)) > 2)));

        // URL slug.
        $slug = $name ? Str::slug($name) : null;

        // ALT text describes the image using the product name + platform origin.
        $altText = $name
            ? Str::limit("{$name}" . ($category ? " — {$category}" : ''), 120)
            : null;

        return [
            'seo_title' => $seoTitle ?: null,
            'seo_description' => $metaDescription ?: null,
            'keywords' => array_slice($keywords, 0, 15),
            'slug' => $slug,
            'alt_text' => $altText,
        ];
    }

    /**
     * Extract the first N characters worth of complete sentences so the meta
     * description reads naturally and stays faithful to the source copy.
     */
    protected function firstSentences(string $text, int $limit): string
    {
        $text = preg_replace('/#[a-zA-Z0-9_]+/', '', $text); // strip hashtags for readability
        $text = trim(preg_replace('/\s+/', ' ', strip_tags($text)) ?? '');

        if ($text === '') {
            return '';
        }

        if (mb_strlen($text) <= $limit) {
            return $text;
        }

        $cut = mb_substr($text, 0, $limit);
        $lastStop = max(mb_strrpos($cut, '.'), mb_strrpos($cut, '!'), mb_strrpos($cut, '?'));

        return trim(mb_substr($cut, 0, $lastStop > 40 ? $lastStop + 1 : $limit));
    }
}