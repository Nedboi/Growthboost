# GrowthBoost AI Architecture

## Version: 1.0

## Status: Production Ready

---

## OVERVIEW

GrowthBoost is a **multi-tenant AI-powered business growth platform** that functions as an AI Growth Intelligence and Automation Layer. Every tenant's data is completely isolated and never shared with other tenants.

---

## CORE ARCHITECTURE PRINCIPLES

### 1. Multi-Tenant Isolation (NON-NEGOTIABLE)

- Every AI worker, job, recommendation, customer record, product, order, and analytics record MUST be associated with the correct tenant
- Tenant data NEVER crosses tenant boundaries
- All queries MUST include tenant_id scoping

### 2. Event-Driven Architecture

- Business events trigger AI workflows
- Events flow through the AI Orchestrator
- Workers are dispatched asynchronously via queues

### 3. Separation of Concerns

- Orchestrator decides WHAT needs to happen
- Workers decide HOW to execute
- Commerce providers abstract data access

---

## CURRENT ARCHITECTURE MAPPING

### Laravel Version

- **Laravel 10.x** (PHP 8.1+)

### Multi-Tenancy Implementation

- Custom tenant isolation using `tenant_id` foreign keys
- `App\Models\TenantScope` for model-level scoping
- `app('tenant')` helper for tenant resolution
- Tenants table: `id`, `uid`, `company_name`, `subdomain`, `domain`, `logo_path`, `settings`, `trial_ends_at`, `subscription_ends_at`

### Existing Models with Tenant Scoping

| Model            | Table              | Tenant Fields |
| ---------------- | ------------------ | ------------- |
| Tenant           | tenants            | id, uid       |
| User             | users              | tenant_id     |
| Product          | products           | tenant_id     |
| Content          | contents           | tenant_id     |
| SocialPost       | social_posts       | tenant_id     |
| ConnectedWebsite | connected_websites | tenant_id     |
| BusinessProfile  | business_profiles  | tenant_id     |
| AiRecommendation | ai_recommendations | tenant_id     |
| AiEvent          | ai_events          | tenant_id     |
| AiExecutionLog   | ai_execution_logs  | tenant_id     |
| AiMemoryBank     | ai_memory_banks    | tenant_id     |

### SLE (Smart Logic Engine) Tables

- `service_level_plans` - Tenant-specific automation plans
- `service_level_targets` - Goals and KPIs
- `service_level_activity_logs` - Execution history
- `service_level_reports` - Periodic reports
- `tenant_sle_preferences` - Tenant configuration

---

## DATA FLOW ARCHITECTURE

```
 BUSINESS EVENT
        ↓
[Model Event] → [Event Processor] → [AI Orchestrator]
        ↓                             ↓
   Tenant::created              Determine workers
        ↓                             ↓
   dispatch(DomainEvent)    →   Queue dispatcher
        → tenant_id                 ↓
        → payload                Redis Queue
                                    ↓
                        [Specialized Workers]
                                    ↓
                          [Business Intelligence]
                                    ↓
                         [Recommendations]
                                    ↓
                           [Execution Log]
                                    ↓
                          [Dashboard/Activity]
```

---

## EXISTING AI INFRASTRUCTURE

### Directory Structure

```
app/AI/
├── Orchestrator/
│   └── AIOrchestrator.php          # Core orchestrator
├── Workers/
│   ├── AbstractWorker.php          # Base worker (implements ShouldQueue)
│   ├── ProductIntelligenceWorker.php
│   ├── CustomerIntelligenceWorker.php
│   ├── RecommendationWorker.php
│   ├── SEOWorker.php               # Product SEO
│   ├── SocialWorker.php            # Product social content
│   ├── OrderWorker.php
│   ├── CustomerWorker.php
│   ├── StoreWorker.php
│   ├── NotificationWorker.php
│   ├── BusinessSuccessWorker.php
│   ├── BusinessProfileWorker.php
│   └── TrendWorker.php
├── Contracts/
│   ├── WorkerInterface.php         # handle(), supportsEvent(), getMaxRetries(), getQueue()
│   ├── EventInterface.php
│   └── OrchestratorInterface.php
├── DTO/
│   ├── EventDTO.php                # eventId, eventType, payload, tenantId, metadata
│   └── ExecutionHistoryDTO.php
├── Events/
│   ├── DomainEvent.php             # Base event (dispatchable, serializables models)
│   ├── ProductCreated.php
│   ├── ProductUpdated.php
│   ├── OrderCreated.php
│   ├── OrderCompleted.php
│   ├── CustomerRegistered.php
│   ├── CartAbandoned.php
│   ├── DailySchedule.php
│   ├── WeeklySchedule.php
│   └── MonthlySchedule.php
├── Services/
│   ├── EventProcessorService.php   # Maps events → DomainEvent instances
│   └── ScheduleService.php         # Schedule-based event generation
├── Console/
│   ├── GenerateAiContent.php
│   └── SyncAiWorkers.php
├── Helpers/
│   └── CreatesAiEvents.php
├── AI.php                          # Facade
└── AIServiceProvider.php

app/Jobs/
├── RecommendationWorker.php
├── SeoWorker.php
├── WhatsAppNotificationJob.php
├── SyncSocialAccountsJob.php
├── SocialPostJob.php
├── CampaignWorker.php
└── ... (15+ jobs)
```

### Queue Configuration

```php
// config/ai.php
'queues' => [
    'high'   => 'ai-high',   // Store updates, Order completions
    'medium' => 'ai-medium', // Products, Customers
    'low'    => 'ai-low',    // Notifications
    'batch'  => 'ai-batch',  // Batch processing
]
```

### Existing Tables for AI

| Table                       | Purpose                                                  |
| --------------------------- | -------------------------------------------------------- |
| ai_memory_banks             | Tenant-scoped AI memory                                  |
| ai_knowledge_vaults         | Document knowledge storage                               |
| ai_events                   | Event processing queue                                   |
| ai_execution_logs           | Worker execution history                                 |
| ai_recommendations          | Merchant recommendations                                 |
| ai_recommendations_enhanced | Enhanced recommendations with cross-sell/upsell metadata |
| ai_analysis_logs            | AI analysis records                                      |
| ai_learning_logs            | Learning from outcomes                                   |
| ai_learning_records         | Structured learning records                              |
| ai_memory_entries           | Key-value AI memory (tenant-scoped)                      |
| ai_opportunities            | Growth opportunities with confidence/priority            |
| ai_worker_runs              | AI worker execution observability                        |
| ai_customer_segments        | RFM and behavioural customer segments                    |
| ai_product_insights         | Product view/purchase intelligence                       |
| ai_content_optimizations    | Content optimization records                             |
| ai_performance_metrics      | Before/after performance tracking                        |
| ai_experiment_results       | A/B experiment outcomes                                  |
| scheduled_contents          | Content scheduling                                       |
| content_performances        | Social post metrics                                      |
| seo_scores                  | SEO analysis records                                     |
| social_scores               | Social performance scores                                |
| visibility_scores           | Product visibility metrics                               |
| content_quality_scores      | Content quality assessment                               |
| optimization_reports        | AI optimization reports                                  |
| campaign_performance        | Campaign metrics                                         |
| ai_usage                    | AI cost tracking                                         |
| service_level_plans         | SLE plans                                                |
| service_level_targets       | SLE goals/KPIs                                           |
| service_level_activity_logs | SLE activity history                                     |
| tenant_sle_preferences      | Tenant SLE config                                        |
| communities                 | Tenant communities                                       |
| community_members           | Community membership                                     |
| community_posts             | Community shared posts                                   |
| community_notifications     | Community notifications                                  |
| community_activities        | Community activity log                                   |

---

## TENANT ISOLATION PATTERN

### Model Scoping

```php
// App\Models\Scopes\TenantScope
public function apply(Builder $builder, Model $model)
{
    $tenant = app('tenant');
    if ($tenant && $model->table !== 'tenants') {
        $builder->where($model->getTable().'.tenant_id', $tenant->id);
    }
}
```

### Query Pattern

```php
// Always use tenant-scoped queries
Product::where('tenant_id', $tenantId)->get();

// Or use scope
Product::forTenant($tenantId)->get();

// Never expose tenant_id from user input without authorization
$tenantId = $user->tenant_id; // from authenticated session
```

---

## WORKFLOW EXAMPLES

### New Product Created

```
ProductCreated Event
        ↓
AI Orchestrator
        ↓
[ProductIntelligenceWorker] → Analyze product
        ↓
[SEOWorker] → Generate SEO content
        ↓
[SocialWorker] → Generate social content
        ↓
[RecommendationWorker] → Cross-sell/upsell opportunities
```

### Order Completed

```
OrderCompleted Event
        ↓
AI Orchestrator
        ↓
[CustomerIntelligenceWorker] → Update customer profile
        ↓
[RecommendationWorker] → Related products
        ↓
[SLE] → Trigger follow-up
        ↓
[WhatsApp Worker] → Order update message
```

### Cart Abandoned

```
CartAbandoned Event
        ↓
AI Orchestrator
        ↓
[CustomerIntelligenceWorker] → Intent analysis
        ↓
[RecommendationWorker] → Recovery products
        ↓
[Opportunity Engine] → Create recovery recommendation
        ↓
[WhatsApp Worker] → Send recovery message
        ↓
Merchant approval / Automation
        ↓
Record result for learning
```

---

## COMMERCE PROVIDER ABSTRACTION

### Current Implementation

```
App\Contracts\CommerceConnectorInterface
        ↑
App\Connectors\WooCommerceConnector
```

### Extend for Nazmart, etc:

```php
interface CommerceProviderInterface
{
    public function getProducts(int $tenantId, array $filters = []): Collection;
    public function getOrders(int $tenantId, array $filters = []): Collection;
    public function getCustomers(int $tenantId, array $filters = []): Collection;
    public function getAnalytics(int $tenantId, array $period): array;
    public function getProductUrl(int $tenantId, int $productId): string;
}
```

---

## DATABASE MIGRATIONS TO CREATE

### ai_opportunities

- id, uid, tenant_id, type, priority, confidence, title, description, reason
- recommended_action, estimated_impact, status, created_at, expires_at
- Indices: tenant_id, status, type

### ai_worker_runs

- id, uid, tenant_id, worker, task, input_reference, execution_time
- model, tokens_used, cost, result_status, error, output_reference, created_at
- Indices: tenant_id, worker, created_at

### ai_customer_segments

- id, uid, tenant_id, segment_name, customer_ids (json), criteria (json)
- created_at, updated_at
- Indices: tenant_id, segment_name

### ai_product_insights

- id, uid, tenant_id, product_id, views, clicks, cart_additions
- purchases, conversion_rate, trending_score, recommendations (json)
- Indices: tenant_id, product_id

### ai_content_optimizations

- id, uid, tenant_id, content_id, platform, original_content
- optimized_content, optimization_score, platform_specific, created_at
- Indices: tenant_id, platform

### ai_performance_metrics

- id, uid, tenant_id, metric_type, period_start, period_end
- value_before, value_after, improvement_percentage
- Indices: tenant_id, metric_type, period_start

---

## AI ORCHESTRATOR WORKER MAP (CORRECTED)

The `App\Services\AI\AiOrchestrator` routes events to workers via its worker map. The corrected map references only workers that actually exist in `app/Workers/AI/`:

| Worker Type               | Class                                   |
| ------------------------- | --------------------------------------- |
| `seo-worker`              | `App\Workers\AI\SeoWorker`              |
| `smo-worker`              | `App\Workers\AI\SmoWorker`              |
| `content-worker`          | `App\Workers\AI\ContentWorker`          |
| `customer-success-worker` | `App\Workers\AI\CustomerSuccessWorker`  |
| `analytics-worker`        | `App\Workers\AI\AnalyticsWorker`        |
| `whatsapp-worker`         | `App\Workers\AI\WhatsAppAiWorker`       |
| `learning-worker`         | `App\Workers\AI\LearningAiWorker`       |
| `recommendation-worker`   | `App\Workers\AI\RecommendationAiWorker` |
| `cross-sell-worker`       | `App\Workers\AI\CrossSellAiWorker`      |
| `upsell-worker`           | `App\Workers\AI\UpsellAiWorker`         |
| `inventory-worker`        | `App\Workers\AI\InventoryAiWorker`      |
| `collaboration-worker`    | `App\Workers\AI\CollaborationWorker`    |
| `matching-worker`         | `App\Workers\AI\MatchingWorker`         |
| `ai-optimization`         | `App\Workers\AI\AIOptimizationWorker`   |

## AI DASHBOARD & ACTIVITY FEED

New component: `App\Services\AI\AiDashboardService` provides the "What should I do next?" dashboard:

| Endpoint                                            | Description                                      |
| --------------------------------------------------- | ------------------------------------------------ |
| `GET /api/ai-dashboard`                             | Full dashboard (opportunities, activity, scores) |
| `GET /api/ai-dashboard/activity`                    | Live AI activity feed                            |
| `GET /api/ai-dashboard/opportunities`               | Pending opportunities                            |
| `GET /api/ai-dashboard/top-opportunity`             | Highest-priority opportunity                     |
| `POST /api/ai-dashboard/opportunities/{id}/approve` | Approve opportunity                              |
| `POST /api/ai-dashboard/opportunities/{id}/dismiss` | Dismiss opportunity                              |
| `GET /api/ai-dashboard/performance`                 | AI cost/execution metrics                        |

### Dashboard Sections

- **Top Opportunity**: Highest priority pending opportunity
- **AI Opportunities**: Sorted by priority + confidence
- **AI Activity Feed**: Worker runs + opportunity detection events
- **AI Performance**: 30-day cost, tokens, success rate, worker breakdown
- **Customer Insights**: AI segments, at-risk/high-value counts
- **Product Insights**: Trending, top sellers, low stock
- **Scores**: SEO, SMO, Visibility, Growth
- **Business Health**: Revenue, orders, AOV, health score

## WORKER REGISTRATION

### Adding a New Worker

1. Create worker extending `AbstractWorker`
2. Implement `execute()` and `getSupportedEvents()`
3. Register in `AIOrchestrator::registerDefaultWorkers()`
4. Map worker to job in `AIOrchestrator::mapWorkerToJob()`
5. Add worker type to `App\Services\AI\AiOrchestrator::$workerMap`
6. Create a queue job class in `app/Jobs/AI/`
7. Add `AiWorkerRun::create()` observability tracking
8. Add any new dashboard sections to `AiDashboardService`

### Example Worker Structure

```php
class MyNewWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 90;

    public function getSupportedEvents(): array
    {
        return ['my.custom.event'];
    }

    protected function execute(array $payload): mixed
    {
        $tenantId = $payload['tenant_id'];
        // Validate tenant scoping
        // Process event
        // Store results
        return ['status' => 'completed'];
    }
}
```

---

## SECURITY CONSIDERATIONS

### API Authentication

- Sanctum tokens for API access
- Rate limiting per tenant
- Webhook signature validation

### Data Protection

- Never expose API keys to frontend
- Encrypt sensitive credentials
- Validate input/output

### Authorization

- Always check tenant ownership
- Use policies/gates for sensitive operations

---

## COST CONTROL STRATEGIES

1. **Deterministic Logic for Calculations**
    - Use Laravel for RFM calculations, aggregations
    - Use AI only for reasoning/optimization

2. **Caching**
    - Cache AI results with tenant-specific keys
    - Avoid re-analyzing unchanged data

3. **Execution Limits**
    - Configurable AI call limits per tenant
    - Queue prioritization

---

## OBSERVABILITY

### Execution Logging

Every AI worker execution records:

- tenant_id
- worker class
- task type
- input reference
- execution time
- model/tokens used
- cost
- result status
- error (if any)
- output reference

### Monitoring

- AI cost dashboard
- Worker performance metrics
- Failure rate tracking
- Queue health

---

## NEXT STEPS FOR IMPLEMENTATION

See individual phase implementations for detailed migration and code changes.
