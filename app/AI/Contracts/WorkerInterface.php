<?php

namespace App\AI\Contracts;

interface WorkerInterface
{
    public function handle(array $payload): void;

    public function supportsEvent(string $event): bool;

    public function getMaxRetries(): int;

    public function getQueue(): string;
}