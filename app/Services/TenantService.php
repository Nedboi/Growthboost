<?php

namespace App\Services;

use App\Models\Tenant;
use App\Models\TenantPlan;
use App\Models\TenantSubscription;
use App\Repositories\TenantRepository;
use Illuminate\Support\Str;

class TenantService
{
    public function __construct(
        protected TenantRepository $repository
    ) {}

    public function createTenant(array $data): Tenant
    {
        $data['subdomain'] = Str::slug($data['company_name']);
        $tenant = $this->repository->create($data);

        // Assign default plan if exists
        $defaultPlan = $this->repository->getDefaultPlan();
        if ($defaultPlan) {
            $this->assignPlan($tenant, $defaultPlan);
        }

        return $tenant;
    }

    public function assignPlan(Tenant $tenant, TenantPlan $plan): TenantSubscription
    {
        return $this->repository->createSubscription(
            $tenant->id,
            $plan->id,
            ['status' => 'active']
        );
    }

    public function checkUsageLimit(string $resourceType, int $required = 1): bool
    {
        $tenant = $this->getCurrentTenant();
        if (! $tenant) {
            return false;
        }

        return $this->repository->checkUsageLimit($tenant->id, $resourceType, $required);
    }

    public function recordUsage(string $resourceType, int $amount = 1): void
    {
        $tenant = $this->getCurrentTenant();
        if ($tenant) {
            $this->repository->incrementUsage($tenant->id, $resourceType, $amount);
        }
    }

    public function getCurrentTenant(): ?Tenant
    {
        return app('tenant');
    }

    public function setUserTenant(int $userId, int $tenantId): bool
    {
        $user = \App\Models\User::find($userId);

        return $user ? $user->update(['tenant_id' => $tenantId]) : false;
    }

    public function getTenantUsers(Tenant $tenant): array
    {
        return $tenant->users()->get()->toArray();
    }

    public function addTenantUser(Tenant $tenant, int $userId, string $role = 'member'): void
    {
        $tenant->users()->syncWithoutDetaching([
            $userId => ['role' => $role],
        ]);
    }

    public function removeTenantUser(Tenant $tenant, int $userId): void
    {
        $tenant->users()->detach($userId);
    }
}
