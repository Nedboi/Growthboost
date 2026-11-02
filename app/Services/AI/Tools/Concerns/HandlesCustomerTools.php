<?php

namespace App\Services\AI\Tools\Concerns;

use App\Models\AI\CustomerProfile;
use App\Models\User;
use App\Services\AI\Tools\ToolContext;
use App\Services\AI\Tools\ToolResult;
use Illuminate\Support\Facades\DB;

trait HandlesCustomerTools
{
    protected function searchCustomers(ToolContext $ctx, array $args): ToolResult
    {
        $term = strip_tags((string) $args['query']);
        $limit = min(25, max(1, (int) ($args['limit'] ?? 10)));

        $customers = User::where('tenant_id', $ctx->tenant->id)
            ->where(fn ($q) => $q->where('name', 'like', "%{$term}%")
                ->orWhere('email', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%"))
            ->limit($limit)
            ->get(['id', 'name', 'email', 'phone']);

        return ToolResult::success([
            'count' => $customers->count(),
            'customers' => $customers->map(fn ($u) => [
                'user_id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
            ])->all(),
        ], $customers->isEmpty() ? 'No matching customers found.' : 'Customers found.');
    }

    protected function getCustomer(ToolContext $ctx, array $args): ToolResult
    {
        $user = User::where('tenant_id', $ctx->tenant->id)->find((int) $args['user_id']);

        if (! $user) {
            return ToolResult::error('CUSTOMER_NOT_FOUND', 'The requested customer does not exist.');
        }

        return ToolResult::success([
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
        ], 'Customer retrieved.');
    }

    protected function getCustomerOrders(ToolContext $ctx, array $args): ToolResult
    {
        $userId = (int) $args['user_id'];

        if (! User::where('tenant_id', $ctx->tenant->id)->whereKey($userId)->exists()) {
            return ToolResult::error('CUSTOMER_NOT_FOUND', 'The requested customer does not exist.');
        }

        $limit = min(50, max(1, (int) ($args['limit'] ?? 10)));

        $orders = DB::table('orders')
            ->where('tenant_id', $ctx->tenant->id)
            ->where('user_id', $userId)
            ->orderByDesc('created_at')
            ->limit($limit)
            ->get(['id', 'status', 'total_amount', 'created_at']);

        return ToolResult::success([
            'user_id' => $userId,
            'count' => $orders->count(),
            'orders' => $orders->map(fn ($o) => [
                'order_id' => $o->id,
                'status' => $o->status,
                'total' => (float) $o->total_amount,
                'date' => $o->created_at,
            ])->all(),
        ], 'Customer orders retrieved.');
    }

    protected function getCustomerPreferences(ToolContext $ctx, array $args): ToolResult
    {
        $userId = (int) $args['user_id'];

        $profile = CustomerProfile::forTenant($ctx->tenant->id)
            ->where('user_id', $userId)
            ->first();

        if (! $profile) {
            return ToolResult::success([
                'user_id' => $userId,
                'preferences' => [],
                'tier' => 'standard',
                'note' => 'No intelligence profile built yet; run update_customer_insights.',
            ], 'No customer profile yet.');
        }

        return ToolResult::success([
            'user_id' => $userId,
            'preferences' => $profile->preferences ?? [],
            'facts' => $profile->facts ?? [],
            'tier' => $profile->tier,
        ], 'Customer preferences retrieved.');
    }

    protected function updateCustomerInsights(ToolContext $ctx, array $args): ToolResult
    {
        $profile = app(\App\Services\AI\Workforce\CustomerIntelligenceService::class)
            ->buildProfile($ctx->tenant, (int) $args['user_id']);

        if (! $profile) {
            return ToolResult::error('CUSTOMER_NOT_FOUND', 'The requested customer does not exist.');
        }

        return ToolResult::success([
            'profile_id' => $profile->id,
            'tier' => $profile->tier,
        ], 'Customer intelligence profile refreshed.');
    }

    protected function crossSell(ToolContext $ctx, array $args): ToolResult
    {
        $recs = app(\App\Services\AI\Workforce\ProductRelationshipService::class)
            ->crossSellFor($ctx->tenant, 0, (int) $args['product_id'], (int) ($args['limit'] ?? 5));

        return ToolResult::success(['recommendations' => $recs], 'Cross-sell candidates retrieved.');
    }

    protected function upsell(ToolContext $ctx, array $args): ToolResult
    {
        $recs = app(\App\Services\AI\Workforce\ProductRelationshipService::class)
            ->upsellFor($ctx->tenant, (int) $args['product_id'], (int) ($args['limit'] ?? 3));

        return ToolResult::success(['recommendations' => $recs], 'Upsell candidates retrieved.');
    }

    protected function related(ToolContext $ctx, array $args): ToolResult
    {
        $recs = app(\App\Services\AI\Workforce\ProductRelationshipService::class)
            ->frequentlyBoughtTogether($ctx->tenant, (int) $args['product_id'], (int) ($args['limit'] ?? 5));

        return ToolResult::success(['recommendations' => $recs], 'Related products retrieved.');
    }

    protected function customerRecommendations(ToolContext $ctx, array $args): ToolResult
    {
        $userId = (int) $args['user_id'];

        if (! User::where('tenant_id', $ctx->tenant->id)->whereKey($userId)->exists()) {
            return ToolResult::error('CUSTOMER_NOT_FOUND', 'The requested customer does not exist.');
        }

        $recs = app(\App\Services\AI\Workforce\ProductRelationshipService::class)
            ->recommendForCustomer($ctx->tenant, $userId, (int) ($args['limit'] ?? 5));

        return ToolResult::success(['recommendations' => $recs], 'Customer recommendations retrieved.');
    }

    protected function createRecommendationOpportunity(ToolContext $ctx, array $args): ToolResult
    {
        $record = app(\App\Services\AI\Workforce\GrowthOpportunityService::class)->record($ctx->tenant, [
            'type' => 'ai_recommendation',
            'title' => strip_tags((string) $args['title']),
            'description' => strip_tags((string) ($args['description'] ?? '')),
            'reason' => strip_tags((string) ($args['reason'] ?? '')),
            'confidence' => (float) ($args['confidence'] ?? 0.6),
            'recommended_action' => ['action' => 'review_recommendation'],
            'target' => [
                'user_id' => isset($args['user_id']) ? (int) $args['user_id'] : null,
                'product_id' => isset($args['product_id']) ? (int) $args['product_id'] : null,
            ],
        ]);

        if (! $record) {
            return ToolResult::error('OPPORTUNITY_NOT_RECORDED', 'The opportunity could not be recorded (possibly a duplicate).');
        }

        return ToolResult::success(['opportunity_id' => $record->id], 'Recommendation opportunity recorded for merchant review.');
    }
}
