<?php

namespace App\Jobs\Nazmart;

use App\Models\Nazmart\NazmartIdentityLink;
use App\Models\User;
use App\Services\Nazmart\NazmartIntegrationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ProvisionNazmartIdentityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public int $timeout = 60;

    public array $backoff = [10, 60];

    public function __construct(public int $identityLinkId)
    {
    }

    public function handle(NazmartIntegrationService $service): void
    {
        $link = NazmartIdentityLink::find($this->identityLinkId);
        if (! $link || $link->isLinked()) {
            return;
        }

        $user = User::find($link->user_id);
        if (! $user) {
            $link->update(['status' => NazmartIdentityLink::STATUS_FAILED, 'last_error' => 'user_missing']);

            return;
        }

        try {
            $service->provisionIdentityNow($user);
        } catch (\Throwable $e) {
            // The service recorded the failure; let the queue retry per backoff.
            if ($this->attempts() >= $this->tries) {
                return; // final state already marked failed
            }

            throw $e;
        }
    }
}
