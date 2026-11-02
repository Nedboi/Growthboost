<?php

namespace App\Http\Controllers\Api\V1;

use App\AI\Workers\NotificationWorker;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    public function recent(Request $request)
    {
        $tenantId = $request->user()->tenant_id;
        $preferences = $request->user()->notificationPreferences;

        $notifications = cache()->get("tenant_notifications_{$tenantId}", []);

        return response()->json([
            'notifications' => $notifications,
            'preferences' => $preferences,
        ]);
    }

    public function markRead(Request $request, $id)
    {
        $request->validate(['id' => 'string|SIN']);

        cache()->each(function ($value, $key) use ($id) {
            if (str_contains($key, $id)) {
                cache()->forget($key);
            }
        });

        return response()->json(['message' => 'Notification marked as read']);
    }

    public function test(Request $request)
    {
        $request->validate(['channel' => 'required|in:email,whatsapp,dashboard,push,sms']);

        $tenantId = $request->user()->tenant_id;

        $result = NotificationWorker::dispatch([
            'tenant_id' => $tenantId,
            'type' => 'test',
            'message' => 'Test notification from GrowthBoost',
            'channel' => $request->channel,
        ]);

        return response()->json([
            'message' => "Test notification sent via {$request->channel}",
            'result' => $result,
        ]);
    }

    public function preferences(Request $request)
    {
        $preferences = $request->user()->notificationPreferences;

        return response()->json(['preferences' => $preferences]);
    }

    public function updatePreferences(Request $request)
    {
        $validated = $request->validate([
            'email_notifications' => 'boolean',
            'whatsapp_notifications' => 'boolean',
            'dashboard_notifications' => 'boolean',
            'push_notifications' => 'boolean',
            'sms_notifications' => 'boolean',
            'slack_notifications' => 'boolean',
            'alert_new_order' => 'boolean',
            'alert_inventory_low' => 'boolean',
            'alert_campaign_complete' => 'boolean',
            'alert_seo_completed' => 'boolean',
            'alert_blog_generated' => 'boolean',
            'alert_customer_returning' => 'boolean',
            'alert_trending_product' => 'boolean',
            'alert_price_recommendation' => 'boolean',
            'alert_weekly_performance' => 'boolean',
            'alert_monthly_report' => 'boolean',
        ]);

        $preferences = $request->user()->notificationPreferences;
        $preferences->update($validated);

        cache()->forget('tenant_preferences_' . $request->user()->tenant_id);

        return response()->json([
            'message' => 'Preferences updated successfully',
            'preferences' => $preferences->fresh(),
        ]);
    }
}