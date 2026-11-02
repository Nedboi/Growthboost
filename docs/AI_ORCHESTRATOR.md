# AI Orchestrator Architecture

## Overview

The AI Orchestrator is the central coordination system for GrowthBoost's AI Commerce Operating System. It listens for business events and dispatches work to specialized AI Workers through an event-driven, queue-based architecture.

## Architecture Principles

### SOLID Principles Applied

1. **Single Responsibility**: Each worker handles one specific type of business event
2. **Open/Closed**: Workers can be added without modifying the orchestrator
3. **Liskov Substitution**: Workers implement a common interface
4. **Interface Segregation**: Clean, focused interfaces for workers and orchestrator
5. **Dependency Inversion**: Dependencies injected through constructor

## Directory Structure

```
app/AI/
├── Orchestrator/
│   └── AIOrchestrator.php          # Core orchestrator
├── Workers/
│   ├── AbstractWorker.php          # Base worker implementation
│   ├── StoreWorker.php             # Store lifecycle events
│   ├── ProductWorker.php           # Product events
│   ├── CustomerWorker.php          # Customer events
│   ├── OrderWorker.php             # Order events
│   └── NotificationWorker.php      # Notifications
├── Contracts/
│   ├── WorkerInterface.php         # Worker contract
│   ├── EventInterface.php          # Event contract
│   └── OrchestratorInterface.php   # Orchestrator contract
├── DTO/
│   ├── EventDTO.php                # Event data transfer object
│   └── ExecutionHistoryDTO.php     # Execution tracking
├── Events/
│   ├── DomainEvent.php             # Base event class
│   ├── StoreCreated.php            # Store events
│   ├── ProductCreated.php          # Product events
│   ├── ProductUpdated.php          # Product events
│   ├── PriceChanged.php            # Price events
│   ├── InventoryChanged.php        # Inventory events
│   ├── CustomerRegistered.php      # Customer events
│   ├── CustomerViewedProduct.php   # Customer events
│   ├── OrderCreated.php            # Order events
│   ├── OrderCompleted.php          # Order events
│   ├── CartAbandoned.php           # Cart events
│   ├── ReviewAdded.php             # Review events
│   ├── CouponCreated.php           # Coupon events
│   ├── LowStock.php                # Inventory alerts
│   ├── BackInStock.php             # Inventory alerts
│   ├── CustomerBirthday.php        # Customer events
│   ├── DailySchedule.php           # Schedule events
│   ├── WeeklySchedule.php          # Schedule events
│   └── MonthlySchedule.php         # Schedule events
├── Services/
│   ├── ScheduleService.php         # Schedule management
│   └── EventProcessorService.php   # Event processing
├── Console/
│   ├── GenerateAiContent.php       # Artisan command
│   └── SyncAiWorkers.php           # Artisan command
├── Helpers/
│   └── CreatesAiEvents.php         # Event creation trait
├── AI.php                          # Facade
└── AIServiceProvider.php           # Service provider
```

## Supported Events

| Event Type | Description | Responsible Worker |
|------------|-------------|-------------------|
| `store.created` | New store registered | StoreWorker |
| `product.created` | Product added | ProductWorker |
| `product.updated` | Product modified | ProductWorker |
| `product.price_changed` | Price updated | ProductWorker |
| `product.inventory_changed` | Stock updated | ProductWorker |
| `customer.registered` | New customer | CustomerWorker |
| `customer.viewed_product` | Product viewed | CustomerWorker |
| `customer.birthday` | Customer birthday | CustomerWorker |
| `cart.abandoned` | Cart abandoned | CustomerWorker |
| `order.created` | Order placed | OrderWorker |
| `order.completed` | Order fulfilled | OrderWorker |
| `review.added` | Product review | ProductWorker |
| `coupon.created` | Coupon issued | StoreWorker |
| `inventory.low_stock` | Low stock alert | ProductWorker |
| `inventory.back_in_stock` | Stock replenished | CustomerWorker |
| `customer.birthday` | Customer birthday | CustomerWorker |
| `schedule.daily` | Daily automation | All Workers |
| `schedule.weekly` | Weekly automation | All Workers |
| `schedule.monthly` | Monthly automation | All Workers |

## Flow Diagram

```
[Business Event]
       ↓
[Event Processor]
       ↓
[AI Orchestrator] → Determine Workers
       ↓
[Queue Dispatcher] → Redis Queue
       ↓
[Worker Processes]
       ↓
[Execution History]
       ↓
[Dashboard Notifications]
```

## Worker Configuration

Each worker is configured through `config/ai.php`:

```php
'workers' => [
    'product' => [
        'class' => \App\AI\Workers\ProductWorker::class,
        'events' => ['product.created', 'product.updated', ...],
        'queue' => 'ai-medium',
        'timeout' => 30,
    ],
],
```

## Queue Configuration

Different priority queues:

- `ai-high`: Store updates, Order completions
- `ai-medium`: Products, Customers
- `ai-low`: Notifications, background tasks

## Error Handling

- Automatic retry with exponential backoff
- Maximum retry limits configurable per worker
- Failed executions logged to AI channel
- Dashboard notifications for monitoring

## Usage Examples

### Dispatching an Event

```php
use App\AI\Facades\AI;
use App\AI\Events\ProductCreated;
use App\AI\DTO\EventDTO;

$eventDto = new EventDTO(
    eventId: 'evt_123',
    eventType: 'product.created',
    payload: ['product_id' => 1, 'name' => 'Product Name'],
    tenantId: 1
);

$event = new ProductCreated($eventDto);
AI::dispatch($event);
```

### Using the Facade

```php
use App\AI\Facades\AI;

// Get workers for an event
$workers = AI::getWorkersForEvent('product.created');

// Track execution
AI::trackExecution('evt_123', ProductWorker::class, 'queued');

// Get execution history
$history = AI::getExecutionHistory('evt_123');
```

## Testing

Run tests with:
```bash
php artisan test tests/Feature/AI/
php artisan test tests/Unit/AI/
```

## Queue Workers

Start queue workers:
```bash
php artisan queue:work --queue=ai-high,ai-medium,ai-low
```

## Maintenance Commands

```bash
php artisan ai:sync-workers        # List all registered workers
php artisan ai:generate --tenant=1 # Generate AI content
```

## Helper Trait Usage

For convenient event dispatching in models or services:

```php
use CreatesAiEvents;

class Product
{
    use CreatesAiEvents;

    public static function created(Product $product): void
    {
        static::publishProductCreated([
            'product_id' => $product->id,
            'name' => $product->name,
            'price' => $product->price,
        ], $product->tenant_id);
    }
}
```

## Dashboard Integration

Execution history is available for dashboard widgets:
- Worker performance metrics
- Event processing timelines
- Failure rate tracking
- Retry statistics