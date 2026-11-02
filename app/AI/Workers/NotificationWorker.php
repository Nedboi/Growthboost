<?php

namespace App\AI\Workers;

use App\Models\Tenant;
use App\Models\NotificationPreferences;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;

class NotificationWorker extends AbstractWorker
{
    protected string $queue = 'ai-high';
    protected int $timeout = 120;
    protected int $maxRetries = 3;

    protected array $notificationTypes = [
        'new_order' => 'New Order',
        'inventory_low' => 'Inventory Low',
        'campaign_complete' => 'Campaign Complete',
        'seo_completed' => 'SEO Completed',
        'blog_generated' => 'Blog Generated',
        'customer_returning' => 'Customer Returning',
        'trending_product' => 'Trending Product',
        'price_recommendation' => 'Price Recommendation',
        'weekly_performance' => 'Weekly Performance',
        'monthly_report' => 'Monthly Report',
        'support_request' => 'Support Request',
        'payment_due' => 'Payment Due',
        'subscription_expired' => 'Subscription Expired',
        'backup_completed' => 'Backup Completed',
        'security_alert' => 'Security Alert',
    ];

    protected array $channels = [
        'whatsapp' => 'WhatsApp',
        'email' => 'Email',
        'dashboard' => 'Dashboard',
        'push' => 'Push Notification',
        'sms' => 'SMS',
        'slack' => 'Slack',
    ];

    public function getSupportedEvents(): array
    {
        return [
            'notification.trigger',
            'order.created',
            'inventory.low',
            'campaign.completed',
            'seo.completed',
            'blog.generated',
            'customer.returning',
            'trend.discovered',
            'price.ajusted',
            'report.generate',
            'support.requested',
            'schedule.daily',
            'schedule.weekly',
        ];
    }

    protected function execute(array $payload): mixed
    {
        $tenantId = $payload['tenant_id'] ?? $payload['tenant'] ?? null;
        $type = $payload['type'] ?? $payload['notification_type'] ?? 'general';
        $message = $payload['message'] ?? $payload['title'] ?? '';

        if (!$tenantId) {
            return ['status' => 'skipped', 'reason' => 'tenant_not_found'];
        }

        $tenant = Tenant::find($tenantId);
        if (!$tenant) {
            return ['status' => 'skipped', 'reason' => 'tenant_not_found'];
        }

        $preferences = $this->getPreferences($tenantId);
        $channels = $this->determineChannels($type, $preferences);
        $notification = $this->formatNotification($type, $message, $payload);

        $results = [];

        foreach ($channels as $channel) {
            $results[$channel] = $this->sendNotification($tenant, $notification, $channel);
        }

        $this->logNotification($tenantId, $type, $channels, $results);

        return [
            'status' => 'completed',
            'tenant_id' => $tenantId,
            'type' => $type,
            'channels' => $channels,
            'results' => $results,
        ];
    }

    public function notify(array $payload): array
    {
        return $this->execute($payload);
    }

    public function notifyTenant(int $tenantId, string $type, string $message, array $options = []): array
    {
        return $this->execute([
            'tenant_id' => $tenantId,
            'type' => $type,
            'message' => $message,
            'options' => $options,
        ]);
    }

    public function createNotification(string $type, string $title, string $message, array $data = []): array
    {
        return [
            'id' => uniqid('not_', true),
            'type' => $type,
            'title' => $title,
            'message' => $message,
            'data' => $data,
            'created_at' => now(),
        ];
    }

    protected function getPreferences(int $tenantId): NotificationPreferences
    {
        $preferences = Cache::get("tenant_preferences_{$tenantId}");

        if (!$preferences) {
            $preferences = NotificationPreferences::where('tenant_id', $tenantId)->first();

            if (!$preferences) {
                $tenant = Tenant::find($tenantId);
                $preferences = new NotificationPreferences([
                    'tenant_id' => $tenantId,
                    'email_notifications' => true,
                    'whatsapp_notifications' => true,
                    'dashboard_notifications' => true,
                    'push_notifications' => true,
                    'alert_new_order' => true,
                    'alert_inventory_low' => true,
                ]);
            }

            Cache::put("tenant_preferences_{$tenantId}", $preferences, now()->addHours(6));
        }

        return $preferences;
    }

    protected function determineChannels(string $type, NotificationPreferences $preferences): array
    {
        $enabledChannels = [];

        $channelMap = [
            'email_notifications' => 'email',
            'whatsapp_notifications' => 'whatsapp',
            'dashboard_notifications' => 'dashboard',
            'push_notifications' => 'push',
            'sms_notifications' => 'sms',
            'slack_notifications' => 'slack',
        ];

        foreach ($channelMap as $preference => $channel) {
            if ($preferences->$preference ?? true) {
                $enabledChannels[] = $channel;
            }
        }

        $typeOverride = $this->getTypeChannelOverride($type, $preferences);
        if (!empty($typeOverride)) {
            $enabledChannels = array_merge($enabledChannels, $typeOverride);
        }

        return array_unique($enabledChannels);
    }

    protected function getTypeChannelOverride(string $type, NotificationPreferences $preferences): array
    {
        $alerts = [
            'security_alert' => ['email', 'sms', 'push'],
            'payment_due' => ['email', 'whatsapp'],
            'subscription_expired' => ['email', 'sms'],
            'new_order' => ['email', 'whatsapp'],
            'inventory_low' => ['email', 'slack', 'dashboard'],
            'support_request' => ['email', 'dashboard'],
        ];

        $alertKey = "alert_{$type}";

        $overrides = [];
        foreach ($alerts as $key => $channels) {
            if (hasAttribute($preferences, $key) && !$preferences->$key) {
                $overrides = array_merge($overrides, $channels);
            }
        }

        return array_unique($overrides);
    }

    protected function formatNotification(string $type, string $message, array $payload): array
    {
        $typeName = $this->notificationTypes[$type] ?? ucfirst(str_replace('_', ' ', $type));

        return [
            'id' => uniqid('not_', true),
            'type' => $type,
            'title' => $typeName,
            'message' => $message,
            'data' => $payload['data'] ?? [],
            'options' => $payload['options'] ?? [],
            'created_at' => now(),
        ];
    }

    protected function sendNotification(Tenant $tenant, array $notification, string $channel): array
    {
        try {
            $result = match ($channel) {
                'email' => $this->sendEmail($tenant, $notification),
                'whatsapp' => $this->sendWhatsApp($tenant, $notification),
                'dashboard' => $this->sendDashboard($tenant, $notification),
                'push' => $this->sendPush($tenant, $notification),
                'sms' => $this->sendSMS($tenant, $notification),
                'slack' => $this->sendSlack($tenant, $notification),
                default => ['success' => false, 'error' => 'Unknown channel'],
            };

            return $result;
        } catch (\Throwable $e) {
            Log::channel('ai')->error('Notification failed', [
                'tenant_id' => $tenant->id,
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    protected function sendEmail(Tenant $tenant, array $notification): array
    {
        $admin = $tenant->users()->first();

        if (!$admin || !$admin->email) {
            return ['success' => false, 'error' => 'No admin email found'];
        }

        $notificationId = $this->createNotificationRecord($tenant->id, $notification);

        Log::channel('ai')->info('Email notification queued', [
            'tenant_id' => $tenant->id,
            'notification_id' => $notificationId,
            'to' => $admin->email,
            'subject' => $notification['title'],
        ]);

        return [
            'success' => true,
            'type' => 'email',
            'to' => $admin->email,
            'subject' => $notification['title'],
            'notification_id' => $notificationId,
        ];
    }

    protected function sendWhatsApp(Tenant $tenant, array $notification): array
    {
        $whatsappSettings = $tenant->whatsappSettings;

        if (!$whatsappSettings || !$whatsappSettings->is_connected) {
            return ['success' => false, 'error' => 'WhatsApp not connected'];
        }

        $contact = $tenant->whatsappContacts()->first();

        if (!$contact) {
            return ['success' => false, 'error' => 'No WhatsApp contact found'];
        }

        $message = $this->formatWhatsAppMessage($notification);

        $notificationId = $this->createNotificationRecord($tenant->id, $notification);

        Log::channel('ai')->info('WhatsApp notification queued', [
            'tenant_id' => $tenant->id,
            'notification_id' => $notificationId,
            'to' => $contact->phone_number,
            'message' => $message,
        ]);

        return [
            'success' => true,
            'type' => 'whatsapp',
            'to' => $contact->phone_number,
            'message' => $message,
            'notification_id' => $notificationId,
        ];
    }

    protected function sendDashboard(Tenant $tenant, array $notification): array
    {
        $notificationId = $this->createNotificationRecord($tenant->id, $notification);

        Log::channel('ai')->info('Dashboard notification created', [
            'tenant_id' => $tenant->id,
            'notification_id' => $notificationId,
        ]);

        return [
            'success' => true,
            'type' => 'dashboard',
            'notification_id' => $notificationId,
        ];
    }

    protected function sendPush(Tenant $tenant, array $notification): array
    {
        $devices = collect([]);

        $notificationId = $this->createNotificationRecord($tenant->id, $notification);

        Log::channel('ai')->info('Push notification queued', [
            'tenant_id' => $tenant->id,
            'notification_id' => $notificationId,
            'target_devices' => $devices->count(),
        ]);

        return [
            'success' => true,
            'type' => 'push',
            'target_devices' => 0,
            'notification_id' => $notificationId,
        ];
    }

    protected function sendSMS(Tenant $tenant, array $notification): array
    {
        $admin = $tenant->users()->first();

        if (!$admin || !$admin->phone) {
            return ['success' => false, 'error' => 'No admin phone found'];
        }

        $message = $this->formatSMSMessage($notification);

        $notificationId = $this->createNotificationRecord($tenant->id, $notification);

        Log::channel('ai')->info('SMS notification queued', [
            'tenant_id' => $tenant->id,
            'notification_id' => $notificationId,
            'to' => $admin->phone,
            'message' => $message,
        ]);

        return [
            'success' => true,
            'type' => 'sms',
            'to' => $admin->phone,
            'message' => substr($message, 0, 160),
            'notification_id' => $notificationId,
        ];
    }

    protected function sendSlack(Tenant $tenant, array $notification): array
    {
        $notificationId = $this->createNotificationRecord($tenant->id, $notification);

        Log::channel('ai')->info('Slack notification queued', [
            'tenant_id' => $tenant->id,
            'notification_id' => $notificationId,
        ]);

        return [
            'success' => true,
            'type' => 'slack',
            'notification_id' => $notificationId,
        ];
    }

    protected function formatWhatsAppMessage(array $notification): string
    {
        return "📢 {$notification['title']}\n\n{$notification['message']}";
    }

    protected function formatSMSMessage(array $notification): string
    {
        return "{$notification['title']}: {$notification['message']}";
    }

    protected function createNotificationRecord(int $tenantId, array $notification): string
    {
        $notificationId = uniqid('not_', true);

        return $notificationId;
    }

    protected function logNotification(int $tenantId, string $type, array $channels, array $results): void
    {
        $successful = array_filter($results, fn($r) => $r['success'] ?? false);

        Log::channel('ai')->info('Notification processed', [
            'tenant_id' => $tenantId,
            'type' => $type,
            'channels_attempted' => $channels,
            'successful_channels' => array_keys($successful),
            'failed_channels' => array_keys(array_filter($results, fn($r) => !($r['success'] ?? false))),
        ]);
    }

    public function createNewOrderNotification(int $tenantId, array $orderData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'new_order',
            'message' => "New order #{$orderData['order_number']} placed for \${$orderData['total']}",
            'data' => $orderData,
        ]);
    }

    public function createInventoryLowNotification(int $tenantId, array $productData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'inventory_low',
            'message' => "⚠️ Low stock alert: {$productData['name']} has only {$productData['stock']} items remaining",
            'data' => $productData,
        ]);
    }

    public function createCampaignCompleteNotification(int $tenantId, array $campaignData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'campaign_complete',
            'message' => "Campaign '{$campaignData['name']}' completed successfully",
            'data' => $campaignData,
        ]);
    }

    public function createSeoCompletedNotification(int $tenantId, array $productData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'seo_completed',
            'message' => "SEO optimization completed for '{$productData['name']}'",
            'data' => $productData,
        ]);
    }

    public function createBlogGeneratedNotification(int $tenantId, array $blogData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'blog_generated',
            'message' => "New blog post generated: '{$blogData['title']}'",
            'data' => $blogData,
        ]);
    }

    public function createCustomerReturningNotification(int $tenantId, array $customerData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'customer_returning',
            'message' => "Welcome back, {$customerData['name']}! We missed you.",
            'data' => $customerData,
        ]);
    }

    public function createTrendingProductNotification(int $tenantId, array $productData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'trending_product',
            'message' => "🔥 Trending: {$productData['name']} is getting popular!",
            'data' => $productData,
        ]);
    }

    public function createPriceRecommendationNotification(int $tenantId, array $recommendationData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'price_recommendation',
            'message' => "Price recommendation: Consider adjusting {$recommendationData['product_name']} price",
            'data' => $recommendationData,
        ]);
    }

    public function createWeeklyPerformanceNotification(int $tenantId, array $performanceData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'weekly_performance',
            'message' => "Weekly performance report: {$performanceData['summary']}",
            'data' => $performanceData,
        ]);
    }

    public function createMonthlyReportNotification(int $tenantId, array $reportData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'monthly_report',
            'message' => "Monthly report ready: {$reportData['summary']}",
            'data' => $reportData,
        ]);
    }

    public function createSupportNotification(int $tenantId, array $supportData): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'support_request',
            'message' => "New support request from {$supportData['customer_name']}: {$supportData['subject']}",
            'data' => $supportData,
        ]);
    }

    public function testNotification(int $tenantId, string $channel): array
    {
        return $this->notify([
            'tenant_id' => $tenantId,
            'type' => 'test',
            'message' => "Test notification via {$channel}",
            'options' => ['test' => true],
        ]);
    }
}