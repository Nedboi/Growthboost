<?php

namespace App\AI\Workers;

use App\AI\Contracts\WorkerInterface;
use App\AI\DTO\ExecutionHistoryDTO;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

abstract class AbstractWorker implements ShouldQueue, WorkerInterface
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    protected int $maxRetries = 3;
    protected string $queue = 'ai-low';
    protected int $timeout = 60;
    protected int $attempt = 1;

    public function __construct(
        protected array $context = []
    ) {}

    public function handle(array $payload): void
    {
        $this->attempt = $payload['attempt'] ?? 1;

        try {
            $this->logExecution($payload, 'started');

            $result = $this->execute($payload);

            $this->logExecution($payload, 'success', $result);

        } catch (\Throwable $e) {
            $this->handleFailure($payload, $e);

            if ($this->attempt < $this->getMaxRetries()) {
                $this->retry($payload);
            }

            throw $e;
        }
    }

    abstract protected function execute(array $payload): mixed;

    protected function handleFailure(array $payload, \Throwable $exception): void
    {
        Log::channel('ai')->error('AI Worker Failed', [
            'event_id' => $payload['event_id'] ?? null,
            'worker' => static::class,
            'error' => $exception->getMessage(),
            'attempt' => $this->attempt,
        ]);

        $this->logExecution($payload, 'failed', null, $exception->getMessage());
    }

    protected function retry(array $payload): void
    {
        $payload['attempt'] = $this->attempt + 1;

        static::dispatch($payload)
            ->delay(now()->addMinutes($this->getBackoffMinutes()));
    }

    protected function getBackoffMinutes(): int
    {
        return min(30, pow(2, $this->attempt - 1) * 5);
    }

    protected function logExecution(array $payload, string $status, $data = null, ?string $error = null): void
    {
        $history = new ExecutionHistoryDTO(
            eventId: $payload['event_id'] ?? uniqid('evt_'),
            workerClass: static::class,
            status: $status,
            attempt: $this->attempt,
            errorMessage: $error,
            context: array_merge($this->context, $data ?? [])
        );

        Log::channel('ai')->info('AI Worker Execution', $history->toArray());
    }

    public function getMaxRetries(): int
    {
        return $this->maxRetries;
    }

    public function getQueue(): string
    {
        return $this->queue;
    }

    public function supportsEvent(string $event): bool
    {
        return in_array($event, $this->getSupportedEvents(), true);
    }

    abstract public function getSupportedEvents(): array;
}