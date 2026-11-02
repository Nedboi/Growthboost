<?php

namespace App\Jobs\Nazmart;

use App\Models\Nazmart\NazmartStoreLink;
use App\Services\Nazmart\NazmartClientException;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Refreshes the GrowthBoost-side store link with the authoritative Nazmart
 * status/URL. Never fabricates data: failures keep the last known values and
 * surface the error instead.
 */
class SyncNazmartStoreJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;
    public int $timeout = 60;

    public function __construct(public int $storeLinkId)
    {
    }

    public function handle(NazmartIntegrationService $service): void
    {
        $link = NazmartStoreLink::find($this->storeLinkId);
        if (! $link || ! $link->nazmart_tenant_id) {
            return;
        }

        try {
            $data = $service->client()->getStore($link->user_id, $link->nazmart_tenant_id);
        } catch (NazmartClientException $e) {
            $link->update(['last_error' => $e->errorCode ?? 'error']);

            return;
        }

        $status = $data['status'] ?? $link->status;

        $link->update([
            'storefront_url' => $data['storefront_url'] ?? $link->storefront_url,
            'theme' => $data['theme'] ?? $link->theme,
            'status' => in_array($status, ['active', 'provisioning', 'failed'], true) ? $status : $link->status,
            'domain_status' => $status === 'active' ? 'active' : 'provisioning',
            'last_sync_at' => now(),
            'last_error' => $status === 'failed' ? 'nazmart_reports_failed' : null,
        ]);
    }
}
