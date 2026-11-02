<?php

namespace App\Workers\AI;

use App\Contracts\AI\AiWorkerInterface;
use App\Events\AI\AiEvent;
use App\Models\AI\AiExecutionLog;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

abstract class AiWorker implements AiWorkerInterface
{
    protected string $name;
    protected string $type;
    protected Tenant $tenant;
    protected array $health = [
        'total' => 0,
        'successful' => 0,
        'failed' => 0,
        'last_run' => null,
    ];

    protected int $maxRetries = 3;
    protected int $timeout = 300;

    public function handle(AiEvent $event): mixed
    {
        $this->tenant = $event->tenant;
        $this->health['total']++;
        $this->health['last_run'] = now();

        $log = AiExecutionLog::create([
            'tenant_id' => $event->tenant->id,
            'worker_type' => $this->type,
            'task_type' => get_class($event),
            'input' => $event->payload,
            'started_at' => now(),
        ]);

        try {
            $startTime = microtime(true);
            $result = $this->execute($event);
            $durationMs = (int)((microtime(true) - $startTime) * 1000);

            $log->complete([
                'success' => true,
                'result' => $result,
            ], $event->payload['tokens_used'] ?? 0, $durationMs);

            $this->health['successful']++;

            return $result;
        } catch (\Throwable $e) {
            $log->fail($e->getMessage());
            $this->health['failed']++;

            Log::channel('ai')->error("Worker {$this->name} failed", [
                'tenant_id' => $event->tenant->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    abstract protected function execute(AiEvent $event): mixed;

    /**
     * Tenant-scoped products in the legacy CommerceConnector array shape
     * (id, name, price, categories, stock). CommerceConnectorInterface is
     * optional in workers and normally unbound, so $this->connector->*
     * calls would fatal on null — use these instead.
     */
    protected function connectorProducts(): array
    {
        return \App\Models\Product::forTenant($this->tenant->id)
            ->active()
            ->limit(300)
            ->get(['id', 'name', 'price', 'category', 'stock'])
            ->map(fn ($p) => [
                'id' => $p->id,
                'name' => $p->name,
                'price' => (float) $p->price,
                'categories' => $p->category !== null && $p->category !== '' ? [(string) $p->category] : [],
                'stock' => (int) $p->stock,
            ])
            ->all();
    }

    protected function connectorProduct(int $productId): ?array
    {
        if ($productId <= 0) {
            return null;
        }

        $p = \App\Models\Product::forTenant($this->tenant->id)
            ->find($productId, ['id', 'name', 'price', 'category', 'stock']);

        if (! $p) {
            return null;
        }

        return [
            'id' => $p->id,
            'name' => $p->name,
            'price' => (float) $p->price,
            'categories' => $p->category !== null && $p->category !== '' ? [(string) $p->category] : [],
            'stock' => (int) $p->stock,
        ];
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getType(): string
    {
        return $this->type;
    }

    public function getHealth(): array
    {
        return $this->health;
    }

    public function canHandle(AiEvent $event): bool
    {
        return $event->workerType === $this->type;
    }

    protected function validatePayload(array $requiredKeys, array $payload): bool
    {
        foreach ($requiredKeys as $key) {
            if (!isset($payload[$key])) {
                return false;
            }
        }

        return true;
    }

    protected function sanitizeInput(string $input): string
    {
        return strip_tags($input);
    }

    protected function cacheResult(string $key, mixed $value, int $ttl = 3600): void
    {
        cache()->put($key, $value, $ttl);
    }

    protected function getCachedResult(string $key): mixed
    {
        return cache()->get($key);
    }

    protected function incrementCacheValue(string $key, int $value = 1, int $ttl = 86400): int
    {
        return cache()->increment($key, $value);
    }
}