<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\AI\AiOpportunity;
use App\Models\Tenant;
use App\Services\AI\AiDashboardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AiDashboardController extends Controller
{
    /**
     * Get the full AI dashboard payload for the authenticated tenant.
     */
    public function dashboard(Request $request)
    {
        $tenant = $this->resolveTenant($request);
        $service = new AiDashboardService($tenant);

        return response()->json([
            'status' => 'success',
            'data' => $service->dashboard(),
        ]);
    }

    /**
     * Get the AI activity feed (worker runs + opportunities).
     */
    public function activityFeed(Request $request)
    {
        $tenant = $this->resolveTenant($request);
        $service = new AiDashboardService($tenant);

        $limit = (int) $request->query('limit', 20);

        return response()->json([
            'status' => 'success',
            'data' => $service->activityFeed($limit),
        ]);
    }

    /**
     * Get pending AI opportunities for the tenant.
     */
    public function opportunities(Request $request)
    {
        $tenant = $this->resolveTenant($request);
        $service = new AiDashboardService($tenant);

        $limit = (int) $request->query('limit', 25);

        return response()->json([
            'status' => 'success',
            'data' => $service->opportunities($limit),
        ]);
    }

    /**
     * Get top opportunity (single most important action).
     */
    public function topOpportunity(Request $request)
    {
        $tenant = $this->resolveTenant($request);
        $service = new AiDashboardService($tenant);

        return response()->json([
            'status' => 'success',
            'data' => $service->topOpportunity(),
        ]);
    }

    /**
     * Approve an opportunity.
     */
    public function approveOpportunity(Request $request, int $id)
    {
        $tenant = $this->resolveTenant($request);

        $opportunity = AiOpportunity::forTenant($tenant->id)->find($id);

        if (! $opportunity) {
            return response()->json(['status' => 'error', 'message' => 'Opportunity not found'], 404);
        }

        $opportunity->approve();

        return response()->json([
            'status' => 'success',
            'message' => 'Opportunity approved',
            'data' => $opportunity,
        ]);
    }

    /**
     * Reject/dismiss an opportunity.
     */
    public function dismissOpportunity(Request $request, int $id)
    {
        $tenant = $this->resolveTenant($request);

        $opportunity = AiOpportunity::forTenant($tenant->id)->find($id);

        if (! $opportunity) {
            return response()->json(['status' => 'error', 'message' => 'Opportunity not found'], 404);
        }

        $opportunity->dismiss();

        return response()->json([
            'status' => 'success',
            'message' => 'Opportunity dismissed',
            'data' => $opportunity,
        ]);
    }

    /**
     * Get AI performance/cost metrics for the tenant.
     */
    public function performance(Request $request)
    {
        $tenant = $this->resolveTenant($request);
        $service = new AiDashboardService($tenant);

        return response()->json([
            'status' => 'success',
            'data' => $service->performance(),
        ]);
    }

    /**
     * Resolve the tenant from the authenticated user (never trust user input).
     */
    protected function resolveTenant(Request $request): Tenant
    {
        $user = Auth::user();

        if ($user && $user->tenant_id) {
            return $user->tenant;
        }

        // Fall back to tenant middleware resolution
        $tenant = app('tenant');
        if ($tenant) {
            return $tenant;
        }

        abort(403, 'Tenant not resolved');
    }
}
