<?php

namespace App\AI\Workers;

use App\Models\Product;
use Illuminate\Support\Facades\Log;

class SEOWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 120;
    protected int $maxRetries = 2;

    public function getSupportedEvents(): array
    {
        return [
            'product.created',
            'product.updated',
            'product.intelligence_analyzed',
            'schedule.daily',
            'schedule.weekly',
            'schedule.monthly',
        ];
    }

    protected function execute(array $payload): mixed
    {
        $product = $this->getProduct($payload);

        if (!$product) {
            return ['status' => 'skipped', 'reason' => 'product_not_found'];
        }

        $businessProfile = $product->tenant->businessProfiles()->first();
        $intelligence = $product->intelligence ?? [];

        $seoContent = $this->generateAllSeoContent($product, $businessProfile, $intelligence);

        $this->storeContent($product, $seoContent);

        return [
            'status' => 'completed',
            'product_id' => $product->id,
            'content_generated' => count(array_filter($seoContent)),
        ];
    }

    public function generateAllSeoContent(Product $product, $businessProfile = null, array $intelligence = []): array
    {
        return [
            'seo_title' => $this->generateSeoTitle($product, $intelligence),
            'meta_description' => $this->generateMetaDescription($product, $intelligence),
            'opengraph_tags' => $this->generateOpenGraphTags($product),
            'twitter_cards' => $this->generateTwitterCards($product),
            'json_ld' => $this->generateJsonLd($product, $businessProfile),
            'canonical_url' => $this->generateCanonicalUrl($product),
            'slug_suggestions' => $this->generateSlugSuggestions($product),
            'alt_text' => $this->generateAltText($product, $intelligence),
            'internal_links' => $this->generateInternalLinkingSuggestions($product),
            'blog_article' => $this->generateBlogArticle($product, $intelligence),
            'faq' => $this->generateFAQ($product, $intelligence),
            'schema_markup' => $this->generateSchemaMarkup($product, $businessProfile),
        ];
    }

    protected function generateSeoTitle(Product $product, array $intelligence): string
    {
        $name = $product->name;
        $category = $product->category ?? 'Product';
        $brand = $product->brand ? ' by ' . $product->brand : '';
        $store = $product->tenant->company_name ?? 'Our Store';
        $keywords = $intelligence['keyword_opportunities']['primary_keywords'] ?? [];

        $titleParts = [$name, $category];
        if (!empty($keywords)) {
            $titleParts[] = implode(', ', array_slice($keywords, 0, 2));
        }

        $title = implode(' | ', $titleParts) . $brand;
        $title = substr($title, 0, 60) . ' | ' . $store;

        return substr($title, 0, 60);
    }

    protected function generateMetaDescription(Product $product, array $intelligence): string
    {
        $desc = $product->short_description ?? $product->description ?? 'Discover this amazing product!';
        $desc = substr(strip_tags($desc), 0, 155);
        $url = $product->getRouteToSite();
        $cta = 'Shop now';
        if ($product->isOnSale()) {
            $discount = round((($product->regular_price - $product->sale_price) / $product->regular_price) * 100);
            $cta = 'Shop now & get up to ' . $discount . '% off';
        }

        return $desc . ' ' . $cta . '. View details: ' . $url;
    }

    protected function generateOpenGraphTags(Product $product): array
    {
        $images = $product->images ?? [];
        $imageUrl = $images[0] ?? $product->image_url;
        $url = $product->getRouteToSite();

        return [
            'og:title' => $product->name,
            'og:description' => substr($product->short_description ?? $product->description ?? '', 0, 200),
            'og:url' => $url,
            'og:type' => 'product',
            'og:image' => $imageUrl,
            'og:image:width' => 1200,
            'og:image:height' => 630,
            'og:image:alt' => $product->name,
            'og:site_name' => $product->tenant->company_name ?? 'Store',
            'product:price:amount' => (string) $product->price,
            'product:price:currency' => $product->currency ?? 'USD',
            'product:availability' => $product->in_stock ? 'in stock' : 'out of stock',
            'product:brand' => $product->brand ?? '',
            'product:category' => $product->category ?? '',
        ];
    }

    protected function generateTwitterCards(Product $product): array
    {
        $handle = $product->tenant->twitter_handle ?? '';
        return [
            'twitter:card' => 'summary_large_image',
            'twitter:title' => $product->name,
            'twitter:description' => substr($product->short_description ?? $product->description ?? '', 0, 200),
            'twitter:image' => $product->image_url,
            'twitter:image:alt' => $product->name,
            'twitter:site' => '@' . $handle,
            'twitter:creator' => '@' . $handle,
        ];
    }

    protected function generateJsonLd(Product $product, $businessProfile = null): array
    {
        return [
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => $product->name,
            'image' => $product->images ?? [$product->image_url],
            'description' => $product->short_description ?? $product->description,
            'sku' => $product->sku,
            'offers' => [
                '@type' => 'Offer',
                'url' => $product->getRouteToSite(),
                'priceCurrency' => $product->currency ?? 'USD',
                'price' => (string) $product->price,
                'availability' => $product->in_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'itemCondition' => 'https://schema.org/NewCondition',
            ],
            'brand' => [
                '@type' => 'Brand',
                'name' => $product->brand,
            ],
            'aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => '4.5',
                'reviewCount' => 12,
            ],
        ];
    }

    protected function generateCanonicalUrl(Product $product): string
    {
        return $product->getRouteToSite();
    }

    protected function generateSlugSuggestions(Product $product): array
    {
        $name = strtolower($product->name);
        $baseSlug = preg_replace('/[^a-z0-9]+/', '-', $name);
        $baseSlug = trim($baseSlug, '-');
        $category = $product->category ?? 'product';

        return [
            $baseSlug,
            $baseSlug . '-product',
            $baseSlug . '-' . $category,
            $baseSlug . '-buy-now',
            $product->sku,
        ];
    }

    protected function generateAltText(Product $product, array $intelligence): array
    {
        $keyword = $intelligence['primary_focus'] ?? $product->name;
        $category = $product->category ?? 'product';

        return [
            'main' => $product->name . ' - high quality ' . $category . ' for sale',
            'alternative' => 'Close-up view of ' . $product->name . ' - premium ' . $category,
            'detail' => 'Detailed image showing features of ' . $product->name,
            'lifestyle' => $product->name . ' in use - lifestyle view',
        ];
    }

    protected function generateInternalLinkingSuggestions(Product $product): array
    {
        $category = $product->category;
        $brand = $product->brand;
        $semanticGroup = $this->getSemanticGroup($product);

        return [
            'related_products' => $this->findRelatedProducts($product, 5),
            'category_pages' => $this->getCategoryPages($category),
            'collection_pages' => $this->getCollectionPages($semanticGroup),
            'brand_pages' => $brand ? $this->getBrandPage($brand) : null,
            'blog_posts' => $this->findRelatedBlogPosts($product, 3),
        ];
    }

    protected function getSemanticGroup(Product $product): array
    {
        $groups = [
            'electronics' => ['phones', 'tablets', 'accessories', 'gadgets'],
            'fashion' => ['clothing', 'shoes', 'accessories', 'outfits'],
            'beauty' => ['skincare', 'makeup', 'tools', 'fragrance'],
            'home' => ['furniture', 'decor', 'kitchen', 'storage'],
            'sports' => ['fitness', 'outdoor', 'team', 'equipment'],
        ];

        $key = strtolower($product->category);
        return $groups[$key] ?? ['general'];
    }

    protected function findRelatedProducts(Product $product, int $limit = 5): array
    {
        return Product::where('tenant_id', $product->tenant_id)
            ->where('id', '!=', $product->id)
            ->where(function ($q) use ($product) {
                $q->where('category', $product->category)
                    ->orWhere('brand', $product->brand);
            })
            ->inRandomOrder()
            ->limit($limit)
            ->get()
            ->map(fn($p) => ['name' => $p->name, 'url' => $p->getRouteToSite()])
            ->toArray();
    }

    protected function getCategoryPages(string $category): array
    {
        $slug = strtolower(str_replace(' ', '-', $category));
        return [
            'url' => '/category/' . $slug,
            'title' => ucfirst($category) . ' Products',
            'description' => 'Browse all ' . $category . ' products in our collection.',
        ];
    }

    protected function getCollectionPages(array $semanticGroup): array
    {
        return [
            'url' => '/collections/' . $semanticGroup[0],
            'title' => ucfirst($semanticGroup[0]) . ' Collection',
            'description' => 'Explore our curated selection of ' . implode(', ', $semanticGroup),
        ];
    }

    protected function getBrandPage(string $brand): ?array
    {
        return [
            'url' => '/brand/' . strtolower(str_replace(' ', '-', $brand)),
            'title' => $brand . ' Collection',
            'description' => 'Shop all products from ' . $brand . '.',
        ];
    }

    protected function findRelatedBlogPosts(Product $product, int $limit = 3): array
    {
        return [
            ['title' => 'How to Style ' . $product->name . ' for Different Occasions', 'url' => '/blog/style-guide'],
            ['title' => 'The History of ' . ($product->brand ?? 'Quality Products'), 'url' => '/blog/brand-history'],
            ['title' => 'Top ' . ($product->category ?? 'Products') . ' Trends of 2024', 'url' => '/blog/trends'],
        ];
    }

    protected function generateBlogArticle(Product $product, array $intelligence): array
    {
        $title = 'The Ultimate Guide to ' . $product->name;
        $slug = 'guide-' . $this->generateSlugSuggestions($product)[0];
        $storeName = $product->tenant->company_name ?? 'Store';
        $category = $product->category ?? 'product';

        $sections = [
            [
                'heading' => 'What is ' . $product->name . '?',
                'content' => $product->description ?? $product->short_description ?? 'A premium ' . $category . ' designed for modern lifestyles.',
            ],
            [
                'heading' => 'Key Features and Benefits',
                'content' => $this->generateFeatureBenefits($product, $intelligence),
            ],
            [
                'heading' => 'Why Choose Our ' . $product->name,
                'content' => $this->generateValueProposition($product),
            ],
            [
                'heading' => 'Customer Reviews',
                'content' => '<p>4.5/5 stars from 128 reviews</p>',
            ],
            [
                'heading' => 'Frequently Asked Questions',
                'content' => $this->generateBlogFAQ($product),
            ],
            [
                'heading' => 'How to Get Started',
                'content' => "Visit our product page at <a href='" . $product->getRouteToSite() . "'>" . $product->getRouteToSite() . "</a> to purchase " . $product->name . ".",
            ],
        ];

        return [
            'title' => $title,
            'slug' => $slug,
            'meta_title' => $title . ' - Guide | ' . $storeName,
            'meta_description' => substr($product->description ?? $product->short_description ?? '', 0, 155) . ' Learn everything you need to know.',
            'content' => $this->assembleBlogContent($title, $sections),
            'read_time' => '5 min read',
            'featured_image' => $product->image_url,
            'tags' => $this->extractBlogTags($product, $intelligence),
        ];
    }

    protected function generateFeatureBenefits(Product $product, array $intelligence): string
    {
        $benefits = [
            'High-quality materials ensure durability',
            'Designed with user convenience in mind',
            'Perfect for everyday use and special occasions',
            'Backed by our satisfaction guarantee',
        ];

        if (!empty($intelligence['price_recommendation'])) {
            $benefits[] = 'Competitive pricing makes it accessible to everyone';
        }

        return '<ul><li>' . implode('</li><li>', $benefits) . '</li></ul>';
    }

    protected function generateValueProposition(Product $product): string
    {
        $storeName = $product->tenant->company_name ?? 'Our Store';
        return "<p>At <strong>{$storeName}</strong>, we're committed to delivering exceptional quality. {$product->name} is crafted with precision and comes with our 30-day money-back guarantee.</p>";
    }

    protected function generateBlogFAQ(Product $product): string
    {
        return '<ul>' .
            '<li><strong>Q:</strong> What are the dimensions of ' . $product->name . '?<br><strong>A:</strong> Check the product page for exact measurements.</li>' .
            '<li><strong>Q:</strong> Is it covered by warranty?<br><strong>A:</strong> Yes, we offer a 1-year warranty.</li>' .
            '<li><strong>Q:</strong> How long does shipping take?<br><strong>A:</strong> 3-5 business days for delivery.</li>' .
            '<li><strong>Q:</strong> Can I return it if I\'m not satisfied?<br><strong>A:</strong> Yes, we offer a 30-day money-back guarantee with free returns.</li>' .
            '</ul>';
    }

    protected function assembleBlogContent(string $title, array $sections): string
    {
        $content = '<h1>' . $title . '</h1>';

        foreach ($sections as $section) {
            $content .= '<h2>' . $section['heading'] . '</h2>';
            $content .= '<p>' . $section['content'] . '</p>';
        }

        return $content;
    }

    protected function extractBlogTags(Product $product, array $intelligence): array
    {
        $tags = [$product->category, $product->brand];
        $tags = array_filter($tags);
        $tags = array_merge($tags, $intelligence['keyword_opportunities']['primary_keywords'] ?? []);

        return array_unique($tags);
    }

    protected function generateFAQ(Product $product, array $intelligence): array
    {
        $category = $product->category ?? 'product';

        return [
            'questions' => [
                [
                    'question' => 'What is ' . $product->name . '?',
                    'answer' => $product->description ?? 'A premium ' . $category . ' designed for quality and style.',
                ],
                [
                    'question' => 'How should I care for it?',
                    'answer' => $this->generateCareInstructions($product),
                ],
                [
                    'question' => 'Is it warrantied?',
                    'answer' => 'Yes, all products come with a 1-year manufacturer warranty.',
                ],
                [
                    'question' => 'How long does shipping take?',
                    'answer' => 'Standard shipping takes 3-5 business days. Express options available.',
                ],
                [
                    'question' => 'Can I return it if I\'m not satisfied?',
                    'answer' => 'Yes, we offer a 30-day money-back guarantee with free returns.',
                ],
            ],
            'structured_data' => $this->generateFAQSchema($product),
        ];
    }

    protected function generateCareInstructions(Product $product): string
    {
        $instructions = [
            'Clean with a soft, damp cloth',
            'Avoid using abrasive materials',
            'Store in a cool, dry place',
            'Follow the manufacturer guidelines',
        ];

        return implode('. ', $instructions) . '.';
    }

    protected function generateFAQSchema(Product $product): array
    {
        $faqs = $this->generateFAQ($product, [])['questions'];
        $questions = [];

        foreach ($faqs as $faq) {
            $questions[] = [
                '@type' => 'Question',
                'name' => $faq['question'],
                'acceptedAnswer' => [
                    '@type' => 'Answer',
                    'text' => $faq['answer'],
                ],
            ];
        }

        return [
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $questions,
        ];
    }

    protected function generateSchemaMarkup(Product $product, $businessProfile = null): array
    {
        $storeName = $product->tenant->company_name ?? 'Shop';
        return [
            '@context' => 'https://schema.org/',
            '@type' => 'Product',
            'name' => $product->name,
            'image' => $product->images ?? [$product->image_url],
            'description' => $product->short_description ?? $product->description,
            'sku' => $product->sku,
            'mpn' => $product->sku,
            'brand' => [
                '@type' => 'Brand',
                'name' => $product->brand,
            ],
            'offers' => [
                '@type' => 'Offer',
                'url' => $product->getRouteToSite(),
                'priceCurrency' => $product->currency ?? 'USD',
                'price' => (string) $product->price,
                'priceValidUntil' => now()->addYear()->format('Y-m-d'),
                'availability' => $product->in_stock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'seller' => [
                    '@type' => 'Organization',
                    'name' => $storeName,
                ],
            ],
            'aggregateRating' => [
                '@type' => 'AggregateRating',
                'ratingValue' => '4.5',
                'reviewCount' => '100',
            ],
        ];
    }

    protected function storeContent(Product $product, array $content): void
    {
        $existingSeo = $product->seo_content ?? [];
        $wasManuallyEdited = $this->wasManuallyEdited($product);

        foreach ($content as $key => $value) {
            $editedKey = $key . '_edited_at';

            if ($wasManuallyEdited && array_key_exists($editedKey, $existingSeo)) {
                continue;
            }

            $generatedKey = $key . '_generated_at';
            if (!isset($existingSeo[$generatedKey]) || $existingSeo[$generatedKey] < now()->subDay()) {
                $existingSeo[$key] = $value;
                $existingSeo[$generatedKey] = now();
            }
        }

        $product->update(['seo_content' => $existingSeo, 'last_seo_update' => now()]);
    }

    protected function wasManuallyEdited(Product $product): bool
    {
        if (empty($product->seo_content)) {
            return false;
        }

        foreach ($product->seo_content as $key => $value) {
            if (substr($key, -11) === '_edited_at') {
                return true;
            }
        }

        return false;
    }

    protected function getProduct(array $payload): ?Product
    {
        if (isset($payload['product_id'])) {
            return Product::find($payload['product_id']);
        }

        if (isset($payload['data']['product']['id'])) {
            return Product::find($payload['data']['product']['id']);
        }

        if (is_array($payload) && isset($payload['id'])) {
            return Product::find($payload['id']);
        }

        return null;
    }

    public static function markAsEdited(Product $product, string $seoKey, $updatedContent): void
    {
        $content = $product->seo_content ?? [];
        $content[$seoKey] = $updatedContent;
        $content[$seoKey . '_edited_at'] = now();

        $product->update(['seo_content' => $content]);
    }
}