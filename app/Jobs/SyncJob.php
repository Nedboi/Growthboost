<?php

namespace App\Jobs;

use App\Connectors\WebsiteConnectorFactory;
use App\Models\ConnectedWebsite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class SyncJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 600;

    public function __construct(public ConnectedWebsite $website) {}

    public function handle(WebsiteConnectorFactory $factory): void
    {
        try {
            $connector = $factory->create($this->website);

            // Sync products
            $products = $connector->syncProducts();
            Log::info("Synced {$products->count()} products", [
                'website_id' => $this->website->id,
            ]);

            // Sync categories
            $categories = $connector->syncCategories();
            Log::info("Synced {$categories->count()} categories", [
                'website_id' => $this->website->id,
            ]);

            // Sync media
            $media = $connector->syncMedia();
            Log::info("Synced {$media->count()} media items", [
                'website_id' => $this->website->id,
            ]);

            $this->website->update([
                'last_sync_at' => now(),
                'status' => 'connected',
            ]);

        } catch (\Exception $e) {
            Log::error('Website sync failed', [
                'website_id' => $this->website->id,
                'error' => $e->getMessage(),
            ]);

            $this->website->update([
                'status' => 'error',
                'last_error_at' => now(),
                'last_error_message' => $e->getMessage(),
            ]);
        }
    }
}
