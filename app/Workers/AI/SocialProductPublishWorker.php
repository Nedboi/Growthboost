<?php

namespace App\Workers\AI;

use App\Contracts\AI\CommerceConnectorInterface;
use App\Connectors\Commerce\NazmartConnector;
use App\Connectors\Commerce\WooCommerceConnector;
use App\Events\AI\ProductCreatedFromSocial;
use App\Models\ConnectedWebsite;
use App\Models\Product;
use App\Models\ProductDraft;
use App\Models\SocialContent;
use App\Models\ProductSocialSource;
use App\Models\SocialProductImport;
use App\Models\Tenant;
use App\Services\AI\ServiceLevelEngine;
use App\Services\AnalyticsService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SocialProductPublishWorker extends AiWorker
{
    protected string $name = 'Social Product Publish Worker';
    protected string $type = 'social-publish-worker';

    protected int $maxRetries = 3;
    protected int $timeout = 300;

    protected function execute($event): mixed
    {
        $tenant = $event->tenant;
        $productDraftId = $event->payload['product_id'] ?? $event->payload['product_draft_id'] ?? null;
        $socialContentId = $event->payload['social_content_id'] ?? null;

        if (!$productDraftId && !$socialContentId) {
            return ['status' => 'error', 'message' => 'Missing product identifier'];
        }

        $tenantId = $tenant->id;

        if ($productDraftId) {
            $productDraft = ProductDraft::where('id', $productDraftId)
                ->where('tenant_id', $tenantId)
                ->first();

            if (!$productDraft) {
                return ['status' => 'error', 'message' => 'Product draft not found'];
            }
            
            if (!$socialContentId) {
                $socialContentId = $productDraft->social_content_id;
            }
        } else {
            $socialContent = SocialContent::where('id', $socialContentId)
                ->where('tenant_id', $tenantId)
                ->first();

            if (!$socialContent) {
                return ['status' => 'error', 'message' => 'Social content not found'];
            }
            
            $productDraft = $this->extractFromSocialContent($socialContent);
        }

        // Required-field gate: never publish products with missing required fields.
        if (!$productDraft->isComplete()) {
            $productDraft->update(['status' => ProductDraft::STATUS_REVIEW]);

            return [
                'status' => 'blocked',
                'message' => 'Cannot publish: required fields missing (' . implode(', ', $productDraft->missing_fields) . ')',
                'missing_fields' => $productDraft->missing_fields,
            ];
        }

        $commerceProvider = $this->selectCommerceProvider($tenant);

        if (!$commerceProvider) {
            SocialProductImport::updateOrCreate(
                ['tenant_id' => $tenantId, 'social_content_id' => $socialContentId],
                [
                    'product_draft_id' => $productDraft->id,
                    'status' => SocialProductImport::STATUS_FAILED,
                    'failure_reason' => 'No commerce provider connected',
                ]
            );

            return ['status' => 'error', 'message' => 'No commerce provider configured'];
        }

        $productData = $this->prepareProductData($productDraft);

        $result = $this->publishToCommerce($commerceProvider, $productData);

        if ($result['success']) {
            $product = Product::create(array_merge($productData, [
                'tenant_id' => $tenantId,
                'external_id' => $result['product_id'],
                'external_source' => $commerceProvider->getPlatformName(),
                'slug' => Str::slug($productData['name']),
                'seo_title' => $productDraft->seo_title,
                'seo_description' => $productDraft->seo_description,
                'tags' => array_values(array_unique(array_merge(
                    (array) ($productData['tags'] ?? []),
                    (array) ($productDraft->keywords ?? [])
                ))),
                'images' => $productData['images'] ?? [],
                'status' => 'active',
                // Unknown availability stays NULL — never a fabricated 0.
                'in_stock' => $productData['stock'] !== null ? $productData['stock'] > 0 : null,
            ]));

            $productDraft->update([
                'status' => ProductDraft::STATUS_APPROVED,
                'external_id' => (string) $result['product_id'],
            ]);

            $socialContent = $socialContentId
                ? SocialContent::where('id', $socialContentId)->where('tenant_id', $tenantId)->first()
                : null;

            if ($socialContent) {
                $socialContent->update([
                    'product_id' => $product->id,
                    'sync_status' => SocialContent::STATUS_CONVERTED,
                    'conversion_status' => SocialContent::CONVERSION_PUBLISHED,
                ]);

                // Source provenance (spec): product_id -> social_media_item_id
                // with platform + external media id. Answers "which post
                // created this product?" Idempotent per (tenant, content).
                ProductSocialSource::updateOrCreate(
                    ['tenant_id' => $tenantId, 'social_media_item_id' => $socialContent->id],
                    [
                        'product_id' => $product->id,
                        'platform' => strtolower((string) $socialContent->platform),
                        'external_media_id' => (string) ($socialContent->platform_post_id ?? ''),
                    ]
                );
            }

            // Optional second destination (e.g. 6amMart): best-effort mirror
            // through the hexacom REST connector; NEVER blocks or rewrites
            // the primary (Nazmart) result. Outcome lands on the import row.
            $secondary = $this->publishToSecondary($tenant, $productDraft, $productData);

            // Canonical mapping + product URL (section 13/17).
            $existingMeta = (array) (SocialProductImport::where('tenant_id', $tenantId)
                ->where('social_content_id', $socialContentId)
                ->value('metadata') ?? []);

            $import = SocialProductImport::updateOrCreate(
                ['tenant_id' => $tenantId, 'social_content_id' => $socialContentId],
                [
                    'product_draft_id' => $productDraft->id,
                    'product_id' => $product->id,
                    'commerce_platform' => $commerceProvider->getPlatformName(),
                    'commerce_product_id' => (string) $result['product_id'],
                    'product_url' => $result['product_url'],
                    'status' => SocialProductImport::STATUS_PUBLISHED,
                    'published_at' => now(),
                    'metadata' => array_merge($existingMeta, ['secondary_destination' => $secondary]),
                    'commerce_product_id' => (string) $result['product_id'],
                    'product_url' => $result['product_url'],
                    'status' => SocialProductImport::STATUS_PUBLISHED,
                    'published_at' => now(),
                ]
            );

            event(new ProductCreatedFromSocial(
                $tenant,
                $product->id,
                (string) $socialContentId,
                $commerceProvider->getPlatformName(),
                $product->toArray()
            ));

            // SLE bookkeeping: PRODUCT_CREATED_FROM_SOCIAL activity.
            try {
                app(ServiceLevelEngine::class)->trackActivity($tenant, 'product_created_from_social', $this->type, [
                    'activity_id' => (string) $product->id,
                    'status' => 'completed',
                ]);
            } catch (\Throwable $e) {
                Log::channel('ai')->warning('SLE tracking failed for product creation', ['error' => $e->getMessage()]);
            }

            try {
                app(AnalyticsService::class)->recordEvent(
                    (int) $tenantId,
                    'product_created_from_social',
                    1,
                    $socialContent?->platform ?? $commerceProvider->getPlatformName(),
                    null,
                    $product->id,
                    'product'
                );
            } catch (\Throwable $e) {
                Log::channel('ai')->warning('Analytics failed for product creation', ['error' => $e->getMessage()]);
            }

            // GrowthBoost AI follow-up: SEO / SMO / recommendations via orchestrator.
            $this->triggerFollowUpWorkers($tenant, $product);

            return [
                'status' => 'success',
                'product_id' => $product->id,
                'product_url' => $result['product_url'],
                'external_product_id' => $result['product_id'],
                'import_id' => $import->id,
            ];
        }

        SocialProductImport::updateOrCreate(
            ['tenant_id' => $tenantId, 'social_content_id' => $socialContentId],
            [
                'product_draft_id' => $productDraft->id,
                'status' => SocialProductImport::STATUS_FAILED,
                'failure_reason' => mb_substr((string) ($result['error'] ?? 'Unknown error'), 0, 500),
            ]
        );

        return [
            'status' => 'error',
            'message' => $result['error'] ?? 'Unknown error',
        ];
    }

    /**
     * PRODUCT_CREATED_FROM_SOCIAL -> AI Orchestrator follow-up workers:
     * SEO optimization, SMO optimization, product intelligence /
     * recommendations. Failures here must never fail the publish itself.
     */
    protected function triggerFollowUpWorkers(Tenant $tenant, Product $product): void
    {
        $orchestrator = app(\App\Services\AI\AIOrchestrator::class);

        $followUps = [
            ['worker_type' => 'seo-worker', 'payload' => ['product_id' => $product->id, 'source' => 'social_import']],
            ['worker_type' => 'smo-worker', 'payload' => ['product_id' => $product->id, 'source' => 'social_import']],
            ['worker_type' => 'recommendation-worker', 'payload' => ['product_id' => $product->id, 'source' => 'social_import']],
        ];

        foreach ($followUps as $followUp) {
            try {
                // Queued (priority >= 3) so publish never blocks on follow-ups.
                $orchestrator->route(new \App\Events\AI\WorkerEvent(
                    $tenant,
                    $followUp['worker_type'],
                    $followUp['payload']
                ));
            } catch (\Throwable $e) {
                Log::channel('ai')->warning('Follow-up worker dispatch failed', [
                    'worker_type' => $followUp['worker_type'],
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    protected function selectCommerceProvider(Tenant $tenant): ?CommerceConnectorInterface
    {
        $connectedWebsites = ConnectedWebsite::where('tenant_id', $tenant->id)
            ->where('status', 'connected')
            ->get();

        if ($connectedWebsites->isEmpty()) {
            return null;
        }

        // Primary destination is Nazmart whenever connected (explicit
        // priority, not connection order). Other connected destinations
        // become the fallback in stable order.
        $ordered = $connectedWebsites->sortBy(fn ($w) => match (strtolower((string) $w->connector_type)) {
            'nazmart' => 0,
            'woo-commerce', 'woocommerce' => 1,
            'shopify' => 2,
            default => 3,
        })->values();

        foreach ($ordered as $website) {
            $connectorType = strtolower((string) $website->connector_type);

            $connector = match ($connectorType) {
                'nazmart' => new NazmartConnector($website),
                'woo-commerce', 'woocommerce' => new WooCommerceConnector($website),
                'shopify' => new \App\Connectors\Commerce\ShopifyConnector($website),
                default => null,
            };

            if ($connector && $connector->isConnected()) {
                return $connector;
            }
        }

        return null;
    }

    /**
     * Optional second destination (e.g. 6amMart via the hexacom REST
     * connector): mirrors the already-published product through
     * publishProduct(). Best-effort ONLY — any failure returns a status
     * array and never throws, so the primary result is untouched.
     *
     * The mirror runs only when the merchant connected such a destination
     * (explicit opt-in via ConnectedWebsite); nothing is pushed anywhere
     * the merchant did not connect.
     *
     * @return array{attempted: bool, ...}
     */
    protected function publishToSecondary(Tenant $tenant, ProductDraft $draft, array $productData): array
    {
        $website = ConnectedWebsite::where('tenant_id', $tenant->id)
            ->where('status', 'connected')
            ->whereIn('connector_type', ['hexacom', '6ammart', '6am_mart'])
            ->first();

        if (!$website) {
            return ['attempted' => false, 'reason' => 'no_secondary_destination_connected'];
        }

        try {
            /** @var \App\Contracts\WebsiteConnectorInterface $connector */
            $connector = app(\App\Connectors\WebsiteConnectorFactory::class)->create($website);

            $result = $connector->publishProduct([
                'title' => $productData['name'] ?? $draft->name,
                'name' => $productData['name'] ?? $draft->name,
                'description' => $productData['description'] ?? $draft->description,
                'price' => $productData['price'] ?? $draft->price,
                'sku' => $productData['sku'] ?? $draft->sku,
                'category' => $productData['category'] ?? $draft->category,
                'brand' => $productData['brand'] ?? $draft->brand,
                'currency' => $productData['currency'] ?? $draft->currency,
                'images' => $productData['images'] ?? $draft->images ?? [],
                'video' => $productData['video'] ?? $draft->video,
            ]);

            $ok = ($result['status'] ?? null) === 'success';

            return [
                'attempted' => true,
                'success' => $ok,
                'destination' => $website->connector_type,
                'response' => $ok ? ($result['data'] ?? []) : null,
                'error' => $ok ? null : mb_substr((string) ($result['message'] ?? 'secondary publish failed'), 0, 300),
            ];
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('Secondary destination publish failed', [
                'tenant_id' => $tenant->id,
                'draft_id' => $draft->id,
                'error' => $e->getMessage(),
            ]);

            return ['attempted' => true, 'success' => false, 'error' => mb_substr($e->getMessage(), 0, 300)];
        }
    }

    protected function prepareProductData(ProductDraft $draft): array
    {
        return [
            'sku' => $draft->sku,
            'name' => $draft->name,
            'slug' => $draft->slug ?? Str::slug($draft->name),
            'description' => $draft->description,
            'short_description' => $draft->short_description,
            'category' => $draft->category,
            'subcategory' => $draft->subcategory,
            'brand' => $draft->brand,
            'price' => $draft->price,
            'regular_price' => $draft->regular_price ?? $draft->price,
            'sale_price' => $draft->sale_price,
            // Currency/stock travel as-is (possibly null): no invented
            // defaults at the commerce boundary either. Connectors receive
            // exactly what the merchant confirmed.
            'currency' => $draft->currency,
            'stock' => $draft->stock,
            'images' => $draft->images ?? [],
            'video' => $draft->video,
            'variants' => $draft->variants ?? [],
            'tags' => $draft->tags ?? [],
            'status' => 'active',
        ];
    }

    protected function extractFromSocialContent(SocialContent $socialContent): ProductDraft
    {
        return new ProductDraft([
            'name' => $socialContent->caption,
            'description' => $socialContent->description,
            'images' => $socialContent->media_url ? [$socialContent->media_url] : [],
        ]);
    }

    protected function publishToCommerce(CommerceConnectorInterface $connector, array $productData): array
    {
        $requiredFields = ['name', 'price'];
        $missingFields = array_filter($requiredFields, fn($field) => empty($productData[$field]));

        if (!empty($missingFields)) {
            return [
                'success' => false,
                'error' => 'Missing required fields: ' . implode(', ', $missingFields),
            ];
        }

        $result = $connector->createProduct($productData);

        if ($result instanceof object) {
            $product = $result;
            return [
                'success' => true,
                'product_id' => $product->id ?? null,
                'product_url' => $connector->getProductUrl($product->id ?? ''),
            ];
        }

        if (isset($result['success'])) {
            return [
                'success' => $result['success'],
                'error' => $result['error'] ?? null,
                'product_id' => $result['product_id'] ?? null,
                'product_url' => $result['product_url'] ?? null,
            ];
        }

        return [
            'success' => false,
            'error' => 'Unknown error',
        ];
    }
}