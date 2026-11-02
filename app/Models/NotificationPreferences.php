<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreferences extends Model
{
    protected $fillable = [
        'tenant_id',
        'marketing_alerts',
        'sales_alerts',
        'inventory_alerts',
        'seo_alerts',
        'recommendation_alerts',
        'campaign_alerts',
        'daily_summary',
        'weekly_report',
        'emergency_alerts',
        'notification_channel',
        'custom_alerts',
    ];

    protected $casts = [
        'marketing_alerts' => 'boolean',
        'sales_alerts' => 'boolean',
        'inventory_alerts' => 'boolean',
        'seo_alerts' => 'boolean',
        'recommendation_alerts' => 'boolean',
        'campaign_alerts' => 'boolean',
        'daily_summary' => 'boolean',
        'weekly_report' => 'boolean',
        'emergency_alerts' => 'boolean',
        'custom_alerts' => 'array',
    ];

    public const ALERT_TYPES = [
        'marketing' => 'Marketing Alerts',
        'sales' => 'Sales Alerts',
        'inventory' => 'Inventory Alerts',
        'seo' => 'SEO Alerts',
        'recommendations' => 'Recommendation Alerts',
        'campaigns' => 'Campaign Alerts',
        'daily_summary' => 'Daily Summary',
        'weekly_report' => 'Weekly Report',
        'emergency' => 'Emergency Alerts',
    ];

    public const CHANNELS = [
        'whatsapp' => 'WhatsApp',
        'email' => 'Email',
        'sms' => 'SMS',
        'push' => 'Push Notification',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function getEnabledAlerts(): array
    {
        $enabled = [];

        if ($this->marketing_alerts) $enabled[] = 'marketing';
        if ($this->sales_alerts) $enabled[] = 'sales';
        if ($this->inventory_alerts) $enabled[] = 'inventory';
        if ($this->seo_alerts) $enabled[] = 'seo';
        if ($this->recommendation_alerts) $enabled[] = 'recommendations';
        if ($this->campaign_alerts) $enabled[] = 'campaigns';
        if ($this->daily_summary) $enabled[] = 'daily_summary';
        if ($this->weekly_report) $enabled[] = 'weekly_report';
        if ($this->emergency_alerts) $enabled[] = 'emergency';

        return $enabled;
    }

    public function canReceiveAlert(string $alertType): bool
    {
        return match ($alertType) {
            'marketing' => $this->marketing_alerts,
            'sales' => $this->sales_alerts,
            'inventory' => $this->inventory_alerts,
            'seo' => $this->seo_alerts,
            'recommendations' => $this->recommendation_alerts,
            'campaigns' => $this->campaign_alerts,
            'daily_summary' => $this->daily_summary,
            'weekly_report' => $this->weekly_report,
            'emergency' => $this->emergency_alerts,
            default => false,
        };
    }

    public function isEnabled(string $alertType): bool
    {
        return $this->canReceiveAlert($alertType);
    }
}