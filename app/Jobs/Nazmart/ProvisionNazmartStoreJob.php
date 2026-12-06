<?php

namespace App\Jobs\Nazmart;

use App\Models\Nazmart\NazmartStoreLink;
use App\Models\User;
use App\Services\Nazmart\NazmartClientException;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProvisionNazmartStoreJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 240;

    public array $backoff = [30, 120];

    public function __construct(public int $storeLinkId)
    {
    }

    public function handle(NazmartIntegrationService $service): void
    {
        $link = NazmartStoreLink::find($this->storeLinkId);
        if (! $link) {
            return;
        }

        if ($link->status === NazmartStoreLink::STATUS_ACTIVE && $link->nazmart_tenant_id) {
            return; // idempotent: already provisioned
        }

        $user = User::find($link->user_id);
        if (! $user) {
            $link->update(['status' => NazmartStoreLink::STATUS_FAILED, 'last_error' => 'user_missing']);

            return;
        }

        try {
            // Identity must exist first (no-op when already linked).
            $service->provisionIdentityNow($user);
        } catch (NazmartClientException $e) {
            $link->update(['status' => NazmartStoreLink::STATUS_FAILED, 'last_error' => 'identity:' . ($e->errorCode ?? 'error')]);

            return; // identity failed → retrying store creation cannot help
        }

        try {
            $subdomain = $link->requested_subdomain ?: ($this->slug($link->store_name) ?: 'store-' . $link->id);

            $data = $service->client()->createStore(
                $user->id,
                (int) $link->tenant_id,
                (string) $user->email,
                (string) $user->name,
                $link->phone ?? null,
                $link->business_name ?? $link->store_name,
                $subdomain,
                $link->business_category ?? null,
                $link->theme,
                $link->idempotency_key,
                $link->callback_url ?? null,
            );

            $status = $data['status'] ?? 'provisioning';

            $link->update([
                'nazmart_tenant_id' => $data['tenant_id'] ?? null,
                'storefront_url' => $data['storefront_url'] ?? null,
                'theme' => $data['theme'] ?? $link->theme,
                'status' => $status === 'active' ? NazmartStoreLink::STATUS_ACTIVE : NazmartStoreLink::STATUS_PROVISIONING,
                'domain_status' => $status === 'active' ? 'active' : 'provisioning',
                'last_error' => null,
                'last_sync_at' => now(),
            ]);
        } catch (NazmartClientException $e) {
            Log::warning('[nazmart] store provisioning failed', [
                'store_link_id' => $link->id,
                'error_code' => $e->errorCode,
                'status' => $e->status,
                'correlation_id' => $e->correlationId,
            ]);

            $link->update([
                'status' => NazmartStoreLink::STATUS_FAILED,
                'last_error' => $e->errorCode ?? 'error',
            ]);

            if ($this->attempts() >= $this->tries) {
                return; // final state marked failed; user can retry from dashboard
            }

            throw $e;
        }
    }

    protected function slug(string $name): string
    {
        return strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $name), '-'));
    }
}
