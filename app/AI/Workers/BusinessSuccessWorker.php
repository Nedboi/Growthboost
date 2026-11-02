<?php

namespace App\AI\Workers;

use App\Models\BusinessHealthScore;
use App\Models\BusinessNotification;
use App\Models\BusinessRecommendation;
use App\Models\BusinessReport;
use App\Models\BusinessGoal;
use App\Models\BusinessPrediction;
use App\Models\BusinessSuccessLog;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\Order;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Collection;
use Carbon\Carbon;

class BusinessSuccessWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 300;
    protected int $maxRetries = 3;

    public function getSupportedEvents(): array
    {
        return [
            'schedule.hourly',
            'schedule.daily',
            'schedule.weekly',
            'schedule.monthly',
            'tenant.created',
            'order.completed',
            'product.created',
            'product.updated',
            'sale.completed',
            'review.submitted',
            'customer.login',
            'customer.abandoned',
        ];
    }

    protected function execute(array $payload): mixed
    {
        $tenantId = $payload['tenant_id'] ?? 1;
        $eventType = $payload['event_type'] ?? 'analysis';

        $tenant = Tenant::find($tenantId);
        if (!$tenant) {
            return ['status' => 'skipped', 'reason' => 'tenant_not_found'];
        }

        $context = ['tenant' => $tenant, 'event' => $eventType];

        switch ($eventType) {
            case 'analysis':
                return $this->performAnalysis($tenant);
            case 'daily':
                return $this->performDailyAnalysis($tenant, $context);
            case 'weekly':
                return $this->performWeeklyAnalysis($tenant, $context);
            case 'monthly':
                return $this->performMonthlyAnalysis($tenant, $context);
            case 'event':
                return $this->processEvent($tenant, $payload);
            default:
                return $this->performAnalysis($tenant);
        }
    }

    protected function performAnalysis(Tenant $tenant): array
    {
        $this->log('Starting business analysis', 'info', $tenant->id);

        $healthScore = $this->calculateHealthScore($tenant);
        $predictions = $this->generatePredictions($tenant);
        $recommendations = $this->generateRecommendations($tenant, $healthScore);
        $reports = $this->generateReports($tenant);

        $this->updateHealthScore($tenant->id, $healthScore);
        $this->storeRecommendations($tenant->id, $recommendations);
        $this->storeReports($tenant->id, $reports);

        $notifications = $this->prepareNotifications($tenant, $recommendations);
        foreach ($notifications as $notification) {
            $this->sendNotification($tenant, $notification);
        }

        return [
            'status' => 'completed',
            'health_score' => $healthScore,
            'recommendations_count' => count($recommendations),
            'predictions_count' => count($predictions),
        ];
    }

    protected function calculateHealthScore(Tenant $tenant): array
    {
        $metrics = [
            'sales_growth' => $this->calculateSalesGrowth($tenant),
            'customer_growth' => $this->calculateCustomerGrowth($tenant),
            'inventory_health' => $this->calculateInventoryHealth($tenant),
            'marketing_performance' => $this->calculateMarketingPerformance($tenant),
            'seo_score' => $this->calculateSeoScore($tenant),
            'store_completeness' => $this->calculateStoreCompleteness($tenant),
            'response_time' => $this->calculateResponseTime($tenant),
            'customer_satisfaction' => $this->calculateCustomerSatisfaction($tenant),
            'returning_rate' => $this->calculateReturningRate($tenant),
        ];

        $totalScore = array_sum($metrics) / count($metrics);

        $grade = match (true) {
            $totalScore >= 90 => 'A+',
            $totalScore >= 80 => 'A',
            $totalScore >= 70 => 'B',
            $totalScore >= 60 => 'C',
            $totalScore >= 50 => 'D',
            default => 'F',
        };

        return [
            'score' => round($totalScore, 2),
            'grade' => $grade,
            'components' => $metrics,
            'calculated_at' => now(),
        ];
    }

    protected function generatePredictions(Tenant $tenant): array
    {
        $predictions = [];

        $salesForecast = $this->predictSales($tenant);
        if ($salesForecast) $predictions['sales_forecast'] = $salesForecast;

        $churnRisk = $this->predictChurn($tenant);
        if ($churnRisk) $predictions['churn_risk'] = $churnRisk;

        $demandForecast = $this->predictDemand($tenant);
        if ($demandForecast) $predictions['demand_forecast'] = $demandForecast;

        $trendingProducts = $this->predictTrendingProducts($tenant);
        if ($trendingProducts) $predictions['trending_products'] = $trendingProducts;

        return $predictions;
    }

    protected function generateRecommendations(Tenant $tenant, array $healthScore): Collection
    {
        $recommendations = collect([]);
        $goals = BusinessGoal::where('tenant_id', $tenant->id)->active()->get();
        $goalsByType = $goals->keyBy('type');

        foreach ($healthScore['components'] as $component => $score) {
            if ($score < 50) {
                $recommendations = $recommendations->merge($this->getRecommendationsForLowScore($component, $tenant, $goalsByType));
            } elseif ($score < 70) {
                $recommendations = $recommendations->merge($this->getRecommendationsForMediumScore($component, $tenant, $goalsByType));
            }
        }

        return $recommendations->unique('type')->values();
    }

    protected function detectProblems(Tenant $tenant): array
    {
        $problems = [];

        $ordersLast3Days = Order::where('tenant_id', $tenant->id)
            ->where('created_at', '>=', now()->subDays(3))
            ->count();

        if ($ordersLast3Days === 0) {
            $problems[] = [
                'type' => 'no_orders',
                'severity' => 'warning',
                'message' => 'No orders in the last 3 days',
            ];
        }

        $lowStockProducts = Product::where('tenant_id', $tenant->id)
            ->where('stock', '<=', 5)
            ->where('stock', '>', 0)
            ->count();

        if ($lowStockProducts > 0) {
            $problems[] = [
                'type' => 'low_inventory',
                'severity' => 'warning',
                'message' => "{$lowStockProducts} products have low stock",
            ];
        }

        $missingSeoProducts = Product::where('tenant_id', $tenant->id)
            ->where(function ($q) {
                $q->where('seo_title', null)
                    ->orWhere('seo_description', null);
            })
            ->count();

        if ($missingSeoProducts > 0) {
            $problems[] = [
                'type' => 'missing_seo',
                'severity' => 'info',
                'message' => "{$missingSeoProducts} products missing SEO optimization",
            ];
        }

        return $problems;
    }

    protected function log(string $message, string $level = 'info', ?int $tenantId = null): void
    {
        $logEntry = new BusinessSuccessLog([
            'tenant_id' => $tenantId,
            'log_type' => 'analysis',
            'message' => $message,
            'severity' => $level,
            'data' => ['timestamp' => now()],
        ]);

        $logEntry->save();

        Log::channel('ai')->{$level}('BusinessSuccessWorker', [
            'tenant_id' => $tenantId,
            'message' => $message,
        ]);
    }

    protected function updateHealthScore(int $tenantId, array $healthScore): void
    {
        BusinessHealthScore::updateOrCreate(
            ['tenant_id' => $tenantId],
            $healthScore
        );
    }

    protected function storeRecommendations(int $tenantId, Collection $recommendations): void
    {
        foreach ($recommendations as $recommendation) {
            BusinessRecommendation::create([
                'tenant_id' => $tenantId,
                'type' => $recommendation['type'] ?? 'general',
                'title' => $recommendation['title'] ?? '',
                'description' => $recommendation['message'] ?? '',
                'data' => $recommendation['data'] ?? [],
                'priority' => $recommendation['priority'] ?? 'medium',
                'channel' => $recommendation['channel'] ?? 'dashboard',
            ]);
        }
    }

    protected function storeReports(int $tenantId, array $reports): void
    {
        foreach ($reports as $report) {
            BusinessReport::create([
                'tenant_id' => $tenantId,
                'type' => $report['type'] ?? 'daily',
                'title' => $report['title'] ?? 'Business Report',
                'data' => $report['data'] ?? [],
                'period_start' => $report['period_start'] ?? now()->subDay()->toDateString(),
                'period_end' => $report['period_end'] ?? now()->toDateString(),
                'generated_at' => now(),
            ]);
        }
    }

    protected function prepareNotifications(Tenant $tenant, Collection $recommendations): array
    {
        $notifications = [];

        foreach ($recommendations as $recommendation) {
            if (($recommendation['priority'] ?? 'medium') === 'high') {
                $notifications[] = $this->formatNotification($tenant, $recommendation);
            }
        }

        return $notifications;
    }

    protected function sendNotification(Tenant $tenant, array $notification): void
    {
        $preferences = $tenant->notificationPreferences ?? collect();

        if ($preferences->dashboard_notifications ?? true) {
            BusinessNotification::create([
                'tenant_id' => $tenant->id,
                'channel' => 'dashboard',
                'type' => $notification['type'] ?? 'business_tip',
                'title' => $notification['title'] ?? 'Business Tip',
                'message' => $notification['message'] ?? $notification['description'] ?? '',
                'status' => 'pending',
            ]);
        }

        if ($preferences->email_notifications ?? false) {
            $this->sendEmailNotification($tenant, $notification);
        }

        if ($preferences->whatsapp_notifications ?? false) {
            $this->sendWhatsAppNotification($tenant, $notification);
        }
    }

    protected function formatNotification(Tenant $tenant, array $recommendation): array
    {
        return [
            'type' => $recommendation['type'] ?? 'business_tip',
            'title' => $recommendation['title'] ?? 'Recommendation',
            'message' => $recommendation['message'] ?? $recommendation['description'] ?? '',
            'channel' => $recommendation['channel'] ?? 'dashboard',
            'data' => $recommendation['data'] ?? [],
        ];
    }

    protected function sendEmailNotification(Tenant $tenant, array $notification): void
    {
        // Queue email notification
    }

    protected function sendWhatsAppNotification(Tenant $tenant, array $notification): void
    {
        // Queue WhatsApp notification
    }

    protected function performDailyAnalysis(Tenant $tenant, array $context): array
    {
        $this->log('Performing daily analysis', 'info', $tenant->id);

        $scores = $this->calculateHealthScore($tenant);
        $recommendations = $this->generateRecommendations($tenant, $scores);

        $this->storeRecommendations($tenant->id, $recommendations);

        return ['status' => 'completed', 'action' => 'daily_analysis'];
    }

    protected function performWeeklyAnalysis(Tenant $tenant, array $context): array
    {
        $this->log('Performing weekly analysis', 'info', $tenant->id);

        $weeklyReport = $this->generateWeeklyReport($tenant);
        $this->storeReports($tenant->id, [$weeklyReport]);

        return ['status' => 'completed', 'action' => 'weekly_analysis'];
    }

    protected function performMonthlyAnalysis(Tenant $tenant, array $context): array
    {
        $this->log('Performing monthly analysis', 'info', $tenant->id);

        $monthlyReport = $this->generateMonthlyReport($tenant);
        $predictions = $this->generatePredictions($tenant);

        $this->storeReports($tenant->id, [$monthlyReport]);

        return ['status' => 'completed', 'action' => 'monthly_analysis'];
    }

    protected function processEvent(Tenant $tenant, array $payload): array
    {
        $eventType = $payload['event_type'] ?? 'generic';

        $this->log("Processing event: {$eventType}", 'info', $tenant->id);

        return ['status' => 'event_processed', 'event' => $eventType];
    }

    protected function calculateSalesGrowth(Tenant $tenant): float
    {
        $currentPeriod = Order::where('tenant_id', $tenant->id)
            ->where('created_at', '>=', now()->startOfWeek())
            ->sum('total_amount');

        $previousPeriod = Order::where('tenant_id', $tenant->id)
            ->whereBetween('created_at', [now()->startOfWeek()->subWeek(), now()->startOfWeek()])
            ->sum('total_amount');

        if ($previousPeriod == 0) return $currentPeriod > 0 ? 100 : 0;

        return (($currentPeriod - $previousPeriod) / $previousPeriod) * 100;
    }

    protected function calculateCustomerGrowth(Tenant $tenant): float
    {
        $currentCustomers = $tenant->users()->where('created_at', '>=', now()->startOfWeek())->count();
        $previousCustomers = $tenant->users()->whereBetween('created_at', [now()->startOfWeek()->subWeek(), now()->startOfWeek()])->count();

        if ($previousCustomers == 0) return $currentCustomers > 0 ? 100 : 0;

        return (($currentCustomers - $previousCustomers) / max($previousCustomers, 1)) * 100;
    }

    protected function calculateInventoryHealth(Tenant $tenant): float
    {
        $products = Product::where('tenant_id', $tenant->id)->get();

        if ($products->isEmpty()) return 100;

        $inStock = $products->where('stock', '>', 0)->count();
        $total = $products->count();

        return ($inStock / $total) * 100;
    }

    protected function calculateMarketingPerformance(Tenant $tenant): float
    {
        return 75;
    }

    protected function calculateSeoScore(Tenant $tenant): float
    {
        $products = Product::where('tenant_id', $tenant->id)->get();

        if ($products->isEmpty()) return 50;

        $optimized = $products->filter(function ($p) {
            return !empty($p->seo_title) && !empty($p->seo_description);
        })->count();

        return ($optimized / $products->count()) * 100;
    }

    protected function calculateStoreCompleteness(Tenant $tenant): float
    {
        $completeness = 0;

        if ($tenant->company_name) $completeness += 20;
        if ($tenant->logo_path) $completeness += 20;
        if ($tenant->primary_color) $completeness += 10;
        if ($tenant->brandProfile) $completeness += 10;
        if ($tenant->contactSettings) $completeness += 10;
        if ($tenant->whatsappSettings) $completeness += 10;
        if ($tenant->notificationPreferences) $completeness += 10;
        if ($tenant->businessProfiles) $completeness += 10;

        return $completeness;
    }

    protected function calculateResponseTime(Tenant $tenant): float
    {
        $avg = 24;
        return max(0, 100 - (($avg - 1) * 5));
    }

    protected function calculateCustomerSatisfaction(Tenant $tenant): float
    {
        return 80;
    }

    protected function calculateReturningRate(Tenant $tenant): float
    {
        return 35;
    }

    protected function predictSales(Tenant $tenant): ?array
    {
        $recentOrders = Order::where('tenant_id', $tenant->id)
            ->where('created_at', '>=', now()->subMonth())
            ->sum('total_amount');

        $trend = ($recentOrders / 30) * 7;

        return [
            'predicted_revenue' => round($trend * 0.9, 2),
            'confidence' => 0.75,
            'period' => 'next_week',
        ];
    }

    protected function predictChurn(Tenant $tenant): ?array
    {
        $lastOrder = Order::where('tenant_id', $tenant->id)
            ->orderBy('created_at', 'desc')
            ->first();

        $daysSince = $lastOrder ? $lastOrder->created_at->diffInDays(now()) : 90;

        $probability = min(0.95, $daysSince / 180);

        return [
            'probability' => round($probability, 3),
            'risk_level' => $probability > 0.7 ? 'high' : ($probability > 0.4 ? 'medium' : 'low'),
            'period' => 'next_month',
        ];
    }

    protected function predictDemand(Tenant $tenant): ?array
    {
        return [
            'demand_level' => 'high',
            'estimated_products' => 10,
            'period' => 'next_month',
        ];
    }

    protected function predictTrendingProducts(Tenant $tenant): ?array
    {
        $products = Product::where('tenant_id', $tenant->id)
            ->orderByDesc('views')
            ->limit(5)
            ->get();

        return $products->map(fn($p) => [
            'product_id' => $p->id,
            'name' => $p->name,
            'score' => $p->views,
        ])->toArray();
    }

    protected function generateWeeklyReport(Tenant $tenant): array
    {
        return [
            'type' => 'weekly',
            'title' => 'Weekly Business Report',
            'data' => [
                'revenue' => Order::where('tenant_id', $tenant->id)->where('created_at', '>=', now()->startOfWeek())->sum('total_amount'),
                'orders' => Order::where('tenant_id', $tenant->id)->where('created_at', '>=', now()->startOfWeek())->count(),
                'customers' => $tenant->users()->where('created_at', '>=', now()->startOfWeek())->count(),
            ],
            'period_start' => now()->startOfWeek()->toDateString(),
            'period_end' => now()->endOfWeek()->toDateString(),
        ];
    }

    protected function generateMonthlyReport(Tenant $tenant): array
    {
        return [
            'type' => 'monthly',
            'title' => 'Monthly Business Report',
            'data' => [
                'revenue' => Order::where('tenant_id', $tenant->id)->where('created_at', '>=', now()->subMonth())->sum('total_amount'),
                'orders' => Order::where('tenant_id', $tenant->id)->where('created_at', '>=', now()->subMonth())->count(),
            ],
            'period_start' => now()->subMonth()->toDateString(),
            'period_end' => now()->toDateString(),
        ];
    }

    protected function getRecommendationsForLowScore(string $component, Tenant $tenant, Collection $goals): Collection
    {
        $recommendations = collect([]);

        $messages = [
            'sales_growth' => ['Run a weekend discount.', 'Create a flash sale.', 'Send WhatsApp campaign to customers.'],
            'customer_growth' => ['Target Lagos customers.', 'Run referral campaign.', 'Improve product images.'],
            'inventory_health' => ['Restock low stock products.', 'Check inventory for Product Y.', 'Generate blog article.'],
            'marketing_performance' => ['Post Reel today.', 'Post Product A today.', 'Send WhatsApp campaign.'],
            'seo_score' => ['Improve SEO title.', 'Add more hashtags.', 'Rewrite product descriptions.'],
            'store_completeness' => ['Add product images.', 'Complete brand profile.', 'Set up WhatsApp Business.'],
            'response_time' => ['Improve response to customers.', 'Enable live chat support.'],
            'customer_satisfaction' => ['Improve review ratings.', 'Add FAQs to products.'],
            'returning_rate' => ['Launch loyalty campaign.', 'Create coupon for returning customers.'],
        ];

        $selected = $messages[$component] ?? ['Improve this metric.'];

        foreach ($selected as $message) {
            $recommendations->push([
                'type' => 'improvement',
                'title' => ucfirst($component) . ' Improvement',
                'message' => $message,
                'priority' => 'high',
                'channel' => 'dashboard',
            ]);
        }

        return $recommendations;
    }

    protected function getRecommendationsForMediumScore(string $component, Tenant $tenant, Collection $goals): Collection
    {
        return collect([
            [
                'type' => 'optimization',
                'title' => ucfirst($component) . ' Optimization',
                'message' => 'Continue monitoring and optimizing ' . $component,
                'priority' => 'medium',
                'channel' => 'dashboard',
            ],
        ]);
    }

    public function getHealthScore(int $tenantId): ?BusinessHealthScore
    {
        return BusinessHealthScore::where('tenant_id', $tenantId)->first();
    }

    public function getRecommendations(int $tenantId, string $type = null, int $limit = 10): Collection
    {
        $query = BusinessRecommendation::where('tenant_id', $tenantId);

        if ($type) {
            $query->where('type', $type);
        }

        return $query->orderByDesc('priority')
            ->orderBy('created_at')
            ->limit($limit)
            ->get();
    }

    public function getPredictions(int $tenantId, string $type = null, int $limit = 5): Collection
    {
        $query = BusinessPrediction::where('tenant_id', $tenantId)->active();

        if ($type) {
            $query->where('prediction_type', $type);
        }

        return $query->orderByDesc('confidence')
            ->limit($limit)
            ->get();
    }

    public function generateReport(Tenant $tenant, string $type, array $period): BusinessReport
    {
        $report = new BusinessReport();
        $report->tenant_id = $tenant->id;
        $report->type = $type;
        $report->title = ucfirst($type) . ' Business Report';
        $report->data = $this->collectReportData($tenant, $type, $period);
        $report->period_start = $period['start'] ?? now()->subDay()->toDateString();
        $report->period_end = $period['end'] ?? now()->toDateString();
        $report->generated_at = now();
        $report->save();

        return $report;
    }

    protected function collectReportData(Tenant $tenant, string $type, array $period): array
    {
        return [
            'revenue' => Order::where('tenant_id', $tenant->id)->sum('total_amount'),
            'orders' => Order::where('tenant_id', $tenant->id)->count(),
            'products' => Product::where('tenant_id', $tenant->id)->count(),
            'customers' => $tenant->users()->count(),
            'health_score' => BusinessHealthScore::where('tenant_id', $tenant->id)->value('score') ?? 0,
        ];
    }
}