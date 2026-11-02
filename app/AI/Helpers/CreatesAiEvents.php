<?php

namespace App\AI\Helpers;

use App\AI\DTO\EventDTO;
use App\AI\Events\DomainEvent;
use App\AI\Events\ProductCreated;
use App\AI\Events\ProductUpdated;
use App\AI\Events\PriceChanged;
use App\AI\Events\InventoryChanged;
use App\AI\Events\CustomerRegistered;
use App\AI\Events\OrderCreated;
use App\AI\Events\OrderCompleted;
use App\AI\Facades\AI;

trait CreatesAiEvents
{
    protected function dispatchAiEvent(string $eventType, array $payload, int $tenantId): DomainEvent
    {
        $eventDto = new EventDTO(
            eventId: $payload['event_id'] ?? uniqid('evt_', true),
            eventType: $eventType,
            payload: $payload,
            tenantId: $tenantId,
            createdAt: new \DateTimeImmutable($payload['created_at'] ?? now()->toIso8601String()),
            metadata: $payload['metadata'] ?? []
        );

        $eventClass = $this->getEventClass($eventType);

        if ($eventClass) {
            $event = new $eventClass($eventDto);
            event($event);
            return $event;
        }

        return $this->createGenericEvent($eventDto);
    }

    protected function getEventClass(string $eventType): ?string
    {
        $map = [
            'store.created' => \App\AI\Events\StoreCreated::class,
            'store.updated' => \App\AI\Events\StoreCreated::class,
            'product.created' => ProductCreated::class,
            'product.updated' => ProductUpdated::class,
            'product.price_changed' => PriceChanged::class,
            'product.inventory_changed' => InventoryChanged::class,
            'customer.registered' => CustomerRegistered::class,
            'order.created' => OrderCreated::class,
            'order.completed' => OrderCompleted::class,
        ];

        return $map[$eventType] ?? null;
    }

    protected function createGenericEvent(EventDTO $dto): DomainEvent
    {
        return new class($dto) extends DomainEvent {
            public function __construct(EventDTO $dto)
            {
                parent::__construct($dto);
            }
        };
    }

    protected function publishProductCreated(array $product, int $tenantId): ProductCreated
    {
        $event = $this->dispatchAiEvent('product.created', $product, $tenantId);
        return $event instanceof ProductCreated ? $event : new ProductCreated($event->toDTO());
    }

    protected function publishOrderCompleted(array $order, int $tenantId): OrderCompleted
    {
        $event = $this->dispatchAiEvent('order.completed', $order, $tenantId);
        return $event instanceof OrderCompleted ? $event : new OrderCompleted($event->toDTO());
    }
}