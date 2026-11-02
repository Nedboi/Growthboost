<?php

namespace App\Contracts\AI;

use App\Events\AI\AiEvent;

interface AiWorkerInterface
{
    public function handle(AiEvent $event): mixed;

    public function getName(): string;

    public function getHealth(): array;

    public function canHandle(AiEvent $event): bool;
}