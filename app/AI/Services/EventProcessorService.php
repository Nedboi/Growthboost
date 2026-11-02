<?php

namespace App\AI\Services;

use App\AI\Events\DomainEvent;
use App\AI\Events\EventDTO;
use App\AI\Events\StoreCreated;
use App\AI\Events\ProductCreated;
use App\AI\Events\ProductUpdated;
use App\AI\Events\PriceChanged;
use App\AI\Events\InventoryChanged;
use App\AI\Events\CustomerRegistered;
use App\AI\Events\CustomerViewedProduct;
use App\AI\Events\OrderCreated;
use App\AI\Events\OrderCompleted;
use App\AI\Events\CartAbandoned;
use App\AI\Events\ReviewAdded;
use App\AI\Events\CouponCreated;
use App\AI\Events\LowStock;
use App\AI\Events\BackInStock;
use App\AI\Events\CustomerBirthday;
use App\AI\Events\AiOpportunityIdentified;
use App\AI\Events\BusinessIntelligenceAnalyzed;
use App\AI\Orchestrator\AIOrchestrator;
use Illuminate\Support\Facades\Log;

class EventProcessorService
{
    protected AIOrchestrator $orchestrator;

    protected array $eventMap = [
        'store.created' => StoreCreated::class,
        'product.created' => ProductCreated::class,
        'product.updated' => ProductUpdated::class,
        'product.price_changed' => PriceChanged::class,
        'product.inventory_changed' => InventoryChanged::class,
        'customer.registered' => CustomerRegistered::class,
        'customer.viewed_product' => CustomerViewedProduct::class,
        'customer.birthday' => CustomerBirthday::class,
        'order.created' => OrderCreated::class,
        'order.completed' => OrderCompleted::class,
        'cart.abandoned' => CartAbandoned::class,
        'review.added' => ReviewAdded::class,
        'coupon.created' => CouponCreated::class,
        'inventory.low_stock' => LowStock::class,
        'inventory.back_in_stock' => BackInStock::class,
        'opportunity.identified' => AiOpportunityIdentified::class,
        'business_intelligence.analyzed' => BusinessIntelligenceAnalyzed::class,
    ];

    public function __construct(AIOrchestrator $orchestrator)
    {
        $this->orchestrator = $orchestrator;
    }

    public function processEvent(string $eventType, array $payload, int $tenantId): DomainEvent
    {
        $eventClass = $this->eventMap[$eventType] ?? null;

        if (!$eventClass) {
            Log::channel('ai')->warning('Unknown event type received', [
                'event_type' => $eventType,
                'tenant_id' => $tenantId,
            ]);
            return $this->createGenericEvent($eventType, $payload, $tenantId);
        }

        $dto = new EventDTO(
            eventId: $payload['event_id'] ?? uniqid('evt_', true),
            eventType: $eventType,
            payload: $payload,
            tenantId: $tenantId,
            createdAt: new \DateTimeImmutable($payload['created_at'] ?? now()->toIso8601String()),
            metadata: $payload['metadata'] ?? []
        );

        $event = new $eventClass($dto);

        $this->orchestrator->handleEvent($event);

        return $event;
    }

    public function createEventFromLaravelEvent(object $event): ?DomainEvent
    {
        $eventType = method_exists($event, 'type') 
            ? $event->type 
            : (new \ReflectionClass($event))->getShortName();

        $payload = $this->extractPayload($event);
        $tenantId = $this->extractTenantId($event);

        if (!$tenantId) {
            return null;
        }

        return $this->processEvent($eventType, $payload, $tenantId);
    }

    protected function extractPayload(object $event): array
    {
        if (property_exists($event, 'data')) {
            return is_array($event->data) ? $event->data : ['value' => $event->data];
        }

        return [];
    }

    protected function extractTenantId(object $event): ?int
    {
        if (property_exists($event, 'tenant_id')) {
            return $event->tenant_id;
        }

        if (property_exists($event, 'tenant') && $event->tenant instanceof \App\Models\Tenant) {
            return $event->tenant->id;
        }

        if (property_exists($event, 'store') && $event->store instanceof \App\Models\Store) {
            return $event->store->tenant_id;
        }

        if (property_exists($event, 'product') && $event->product instanceof \App\Models\Product) {
            return $event->product->tenant_id;
        }

        if (property_exists($event, 'order') && $event->order instanceof \App\Models\Order) {
            return $event->order->tenant_id;
        }

        return null;
    }

    protected function createGenericEvent(string $eventType, array $payload, int $tenantId): DomainEvent
    {
        $dto = new EventDTO(
            eventId: $payload['event_id'] ?? uniqid('evt_', true),
            eventType: $eventType,
            payload: $payload,
            tenantId: $tenantId,
            createdAt: new \DateTimeImmutable(),
            metadata: ['is_generic' => true]
        );

        return new class($dto) extends DomainEvent {
            public function __construct(EventDTO $dto)
            {
                parent::__construct($dto);
            }
        };
    }

    public function getMappedEventType(string $originalType): ?string
    {
        return $this->eventMap[$originalType] ?? null;
    }

    public function getAllEventTypes(): array
    {
        return array_keys($this->eventMap);
    }
}