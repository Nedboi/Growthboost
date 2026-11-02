<?php

namespace App\Repositories;

use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Models\TenantSubscription;
use App\Models\UsageLimit;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class TenantRepository
{
    public function create(array $data): Tenant
    {
        return Tenant::create($data);
    }

    public function findById(int $id): ?Tenant
    {
        return Tenant::find($id);
    }

    public function findBySubdomain(string $subdomain): ?Tenant
    {
        return Tenant::where('subdomain', $subdomain)->first();
    }

    public function findByDomain(string $domain): ?Tenant
    {
        return Tenant::where('domain', $domain)->first();
    }

    public function update(Tenant $tenant, array $data): bool
    {
        return $tenant->update($data);
    }

    public function delete(Tenant $tenant): bool
    {
        return $tenant->delete();
    }

    public function paginate(int $perPage = 15): LengthAwarePaginator
    {
        return Tenant::latest()->paginate($perPage);
    }

    // Subscription methods
    public function createSubscription(int $tenantId, int $planId, array $data = []): TenantSubscription
    {
        return TenantSubscription::create(array_merge($data, [
            'tenant_id' => $tenantId,
            'tenant_plan_id' => $planId,
            'starts_at' => now(),
        ]));
    }

    public function getActiveSubscription(int $tenantId): ?TenantSubscription
    {
        return TenantSubscription::where('tenant_id', $tenantId)
            ->running()
            ->first();
    }

    // Usage limit methods
    public function incrementUsage(int $tenantId, string $resourceType, int $amount = 1): void
    {
        $limit = UsageLimit::where('tenant_id', $tenantId)
            ->where('resource_type', $resourceType)
            ->first();

        if ($limit) {
            $limit->increment('used_value', $amount);
        }
    }

    public function getUsage(int $tenantId, string $resourceType): int
    {
        return UsageLimit::where('tenant_id', $tenantId)
            ->where('resource_type', $resourceType)
            ->value('used_value') ?? 0;
    }

    public function setUsageLimit(int $tenantId, string $resourceType, int $limit, string $period = 'monthly'): UsageLimit
    {
        return UsageLimit::updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'resource_type' => $resourceType,
            ],
            [
                'limit_value' => $limit,
                'period' => $period,
                'period_starts_at' => now(),
            ]
        );
    }

    public function checkUsageLimit(int $tenantId, string $resourceType, int $required = 1): bool
    {
        $limit = UsageLimit::where('tenant_id', $tenantId)
            ->where('resource_type', $resourceType)
            ->first();

        if (! $limit) {
            return true;
        }

        if ($limit->isUnlimited()) {
            return true;
        }

        return ($limit->used_value + $required) <= $limit->limit_value;
    }

    // Plan methods
    public function getPlans(): array
    {
        return TenantPlan::active()->get()->toArray();
    }

    public function getDefaultPlan(): ?TenantPlan
    {
        return TenantPlan::default()->first();
    }
}
