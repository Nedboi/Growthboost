<?php

namespace App\Services\Nazmart;

use App\Jobs\Nazmart\ProvisionNazmartIdentityJob;
use App\Jobs\Nazmart\ProvisionNazmartStoreJob;
use App\Jobs\Nazmart\SyncNazmartStoreJob;
use App\Models\Nazmart\NazmartIdentityLink;
use App\Models\Nazmart\NazmartStoreLink;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Orchestrates GrowthBoost-side state for the Nazmart integration:
 * identity provisioning, store provisioning, SSO and status syncing.
 */
class NazmartIntegrationService
{
    public function client(): NazmartClient
    {
        return app(NazmartClient::class);
    }

    public function isConfigured(): bool
    {
        return NazmartClient::enabled();
    }

    /**
     * Non-blocking hook for registration/login flows: queues identity
     * provisioning (or a safe retry for a failed link) without ever breaking
     * the calling flow. A no-op when the integration is not configured.
     */
    public function queueIdentityProvisioning(User $user, bool $forceRetry = false): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        try {
            $this->ensureIdentity($user, $forceRetry);
        } catch (\Throwable $e) {
            // Never let an integration hiccup break registration/login.
            Log::warning('[nazmart] identity queueing failed', [
                'user_id' => $user->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Return the identity link for a GB user, creating a pending row and
     * dispatching provisioning when missing. Never blocks the request path.
     * When $forceRetry is true (explicit user retry), a stuck "provisioning"
     * row is re-dispatched as well.
     */
    public function ensureIdentity(User $user, bool $forceRetry = false): NazmartIdentityLink
    {
        $link = NazmartIdentityLink::where('user_id', $user->id)->first();

        if ($link && $link->isLinked()) {
            return $link;
        }

        if (! $link) {
            $link = NazmartIdentityLink::create([
                'user_id' => $user->id,
                'status' => NazmartIdentityLink::STATUS_PENDING,
            ]);
        }

        if ($forceRetry || $link->status !== NazmartIdentityLink::STATUS_PROVISIONING) {
            $link->update(['status' => NazmartIdentityLink::STATUS_PROVISIONING]);
            ProvisionNazmartIdentityJob::dispatch($link->id);
        }

        return $link;
    }

    /**
     * Synchronously provision the identity (used by jobs and flows that
     * require the link before continuing).
     */
    public function provisionIdentityNow(User $user): NazmartIdentityLink
    {
        $link = NazmartIdentityLink::where('user_id', $user->id)->first()
            ?? NazmartIdentityLink::create(['user_id' => $user->id, 'status' => NazmartIdentityLink::STATUS_PENDING]);

        if ($link->isLinked()) {
            return $link;
        }

        $link->update(['status' => NazmartIdentityLink::STATUS_PROVISIONING]);

        try {
            $data = $this->client()->provisionAccount(
                $user->id,
                (string) $user->email,
                (string) $user->name,
                'identity:' . $user->id,
            );

            $link->update([
                'nazmart_user_id' => (int) ($data['nazmart_user_id'] ?? 0),
                'status' => NazmartIdentityLink::STATUS_LINKED,
                'last_error' => null,
                'attempts' => $link->attempts + 1,
            ]);
        } catch (NazmartClientException $e) {
            $this->markIdentityFailed($link, $e);
            throw $e;
        }

        return $link->refresh();
    }

    /**
     * Create the store link row and dispatch the provisioning job.
     * The unique idempotency key makes repeated clicks/jobs a no-op.
     */
    public function requestStoreCreation(
        User $user,
        string $storeName,
        string $subdomain,
        ?string $theme,
        ?int $tenantId = null,
        ?string $phone = null,
        ?string $businessCategory = null,
        ?string $callbackUrl = null,
        ?string $businessName = null
    ): NazmartStoreLink {
        $tenantId = $tenantId ?? (int) $user->tenant_id;

        $idempotencyKey = 'store:' . $tenantId . ':' . strtolower($subdomain);

        $existing = NazmartStoreLink::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            if ($existing->status === NazmartStoreLink::STATUS_FAILED) {
                $existing->update(['status' => NazmartStoreLink::STATUS_PROVISIONING, 'last_error' => null]);
                ProvisionNazmartStoreJob::dispatch($existing->id);
            }

            return $existing;
        }

        $link = NazmartStoreLink::create([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
            'store_name' => $storeName,
            'business_name' => $businessName ?? $storeName,
            'phone' => $phone,
            'business_category' => $businessCategory,
            'callback_url' => $callbackUrl,
            'requested_subdomain' => strtolower(trim($subdomain)),
            'status' => NazmartStoreLink::STATUS_PROVISIONING,
            'idempotency_key' => $idempotencyKey,
        ]);

        ProvisionNazmartStoreJob::dispatch($link->id);

        return $link;
    }

    /**
     * Build a short-lived SSO URL into the Nazmart panel for the linked user.
     */
    public function ssoUrl(User $user, ?string $store = null): string
    {
        $data = $this->client()->issueSsoTicket($user->id, $store);

        $url = $data['url'] ?? null;
        if (! $url) {
            $base = rtrim((string) (config('nazmart.sso_url') ?: config('nazmart.base_url')), '/');

            return $base . '/integration/sso?ticket=' . rawurlencode((string) ($data['ticket'] ?? ''));
        }

        return $url;
    }

    public function dispatchSync(NazmartStoreLink $link): void
    {
        if ($link->nazmart_tenant_id) {
            SyncNazmartStoreJob::dispatch($link->id);
        }
    }

    protected function markIdentityFailed(NazmartIdentityLink $link, NazmartClientException $e): void
    {
        Log::warning('[nazmart] identity provisioning failed', [
            'user_id' => $link->user_id,
            'error_code' => $e->errorCode,
            'status' => $e->status,
            'correlation_id' => $e->correlationId,
        ]);

        $link->update([
            'status' => NazmartIdentityLink::STATUS_FAILED,
            'attempts' => $link->attempts + 1,
            'last_error' => $e->errorCode ?? 'error',
        ]);
    }
}
