<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TenantMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenant = null;

        // Skip tenant resolution if tenants table doesn't exist (e.g., fresh install / testing)
        if (!\Illuminate\Support\Facades\Schema::hasTable('tenants')) {
            return $next($request);
        }

        // Try to resolve tenant from subdomain
        $host = $request->getHost();
        $subdomain = explode('.', $host)[0] ?? null;

        if ($subdomain && $subdomain !== 'www' && $subdomain !== 'api' && $subdomain !== 'admin') {
            $tenant = \App\Models\Tenant::where('subdomain', $subdomain)->first();
        }

        // Try to resolve tenant from authenticated user (any guard)
        if (! $tenant && Auth::guard('sanctum')->check()) {
            $user = Auth::guard('sanctum')->user();
            $tenant = $user->tenant;

            // Also set tenant_id on user model if not present
            if ($tenant && ! $user->tenant_id) {
                $user->update(['tenant_id' => $tenant->id]);
            }
        }

        // Try to resolve tenant from authenticated user (web guard fallback)
        if (! $tenant && Auth::check()) {
            $user = Auth::user();
            $tenant = $user->tenant;
        }

        // Try to resolve tenant from header (for API requests)
        if (! $tenant) {
            $tenantId = $request->header('X-Tenant-ID');
            if ($tenantId) {
                $tenant = \App\Models\Tenant::find($tenantId);
            }
        }

        if ($tenant) {
            app()->instance('tenant', $tenant);
            view()->share('tenant', $tenant);
        }

        return $next($request);
    }
}