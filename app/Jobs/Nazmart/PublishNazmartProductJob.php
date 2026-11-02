<?php

namespace App\Jobs\Nazmart;

use App\Models\Nazmart\NazmartProductLink;
use App\Services\Nazmart\NazmartClientException;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

/**
 * Creates (or resolves) the canonical Nazmart product for a product post and
 * records the mapping. Social publication is handled by the existing
 * publishing pipeline and reports its own per-channel statuses — a failure
 * there never duplicates the product, and a failure here never fakes success.
 */
class PublishNazmartProductJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 90;

    public array $backoff = [20, 60];

    public function __construct(public int $productLinkId)
    {
    }

    public function handle(NazmartIntegrationService $service): void
    {
        $link = NazmartProductLink::find($this->productLinkId);
        if (! $link) {
            return;
        }

        if ($link->sync_status === NazmartProductLink::SYNC_SYNCED && $link->nazmart_product_id) {
            return; // idempotent retry: product already exists in Nazmart
        }

        $storeLink = $link->storeLink()->first();
        if (! $storeLink || ! $storeLink->isActive()) {
            $link->update(['sync_status' => NazmartProductLink::SYNC_FAILED, 'last_error' => 'store_not_active']);

            return;
        }

        $payload = $link->payload ?? [];
        if (empty($payload['name']) || ! isset($payload['price'])) {
            $link->update(['sync_status' => NazmartProductLink::SYNC_FAILED, 'last_error' => 'missing_required_fields']);

            return;
        }

        try {
            $data = $service->client()->createProduct(
                $storeLink->user_id,
                $storeLink->nazmart_tenant_id,
                [
                    'name' => (string) $payload['name'],
                    'price' => (float) $payload['price'],
                    'sale_price' => $payload['sale_price'] ?? null,
                    'summary' => $payload['summary'] ?? null,
                    'description' => $payload['description'] ?? null,
                    'external_key' => 'gb-link:' . $link->uid,
                    // Marketing/social image (post media) — best-effort; the
                    // Nazmart side ignores it when unsupported.
                    'image_url' => $payload['image_url'] ?? null,
                ],
                'product:' . $link->uid,
            );

            $product = $data['product'] ?? $data;

            $link->update([
                'nazmart_product_id' => (string) ($product['id'] ?? ''),
                'nazmart_product_slug' => $product['slug'] ?? null,
                'product_url' => $product['product_url'] ?? null,
                'sync_status' => NazmartProductLink::SYNC_SYNCED,
                'last_synced_at' => now(),
                'last_error' => null,
            ]);
        } catch (NazmartClientException $e) {
            Log::warning('[nazmart] product creation failed', [
                'product_link_id' => $link->id,
                'error_code' => $e->errorCode,
                'status' => $e->status,
                'correlation_id' => $e->correlationId,
            ]);

            $link->update(['sync_status' => NazmartProductLink::SYNC_FAILED, 'last_error' => $e->errorCode ?? 'error']);

            if ($this->attempts() >= $this->tries) {
                return;
            }

            throw $e;
        }
    }
}
