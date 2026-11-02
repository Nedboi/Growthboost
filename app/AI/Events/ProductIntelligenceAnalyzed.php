<?php

namespace App\AI\Events;

use App\AI\DTO\EventDTO;
use Illuminate\Foundation\Events\Dispatchable;

class ProductIntelligenceAnalyzed
{
    use Dispatchable;

    public const TYPE = 'product.intelligence_analyzed';
    public string $eventId;
    public string $eventType;
    public array $payload;
    public int $tenantId;

    public function __construct($data)
    {
        if ($data instanceof EventDTO) {
            $this->eventId = $data->eventId;
            $this->eventType = $data->eventType;
            $this->payload = $data->payload;
            $this->tenantId = $data->tenantId;
        } else {
            $this->eventId = $data['event_id'] ?? uniqid('evt_');
            $this->eventType = $data['event_type'] ?? self::TYPE;
            $this->payload = $data['payload'] ?? $data;
            $this->tenantId = $data['tenant_id'] ?? ($data['product']['tenant_id'] ?? 0);
        }
    }
}