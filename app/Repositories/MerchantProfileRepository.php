<?php

namespace App\Repositories;

use App\Models\Growth\MerchantProfile;
use App\Models\Tenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class MerchantProfileRepository
{
    public function createForTenant(Tenant $tenant, array $data): MerchantProfile
    {
        return $tenant->merchantProfiles()->create($data);
    }

    public function findByTenant(Tenant $tenant): ?MerchantProfile
    {
        return MerchantProfile::where('tenant_id', $tenant->id)->first();
    }

    public function findById(int $id): ?MerchantProfile
    {
        return MerchantProfile::with('tenant')->find($id);
    }

    public function update(MerchantProfile $profile, array $data): bool
    {
        return $profile->update($data);
    }

    public function delete(MerchantProfile $profile): bool
    {
        return $profile->delete();
    }

    public function existsForTenant(Tenant $tenant): bool
    {
        return MerchantProfile::where('tenant_id', $tenant->id)->exists();
    }

    public function search(string $query, ?string $industry = null, ?string $location = null): LengthAwarePaginator
    {
        $queryBuilder = MerchantProfile::query();

        if ($industry) {
            $queryBuilder->where('industries', 'like', "%{$industry}%")
                ->orWhere('store_category', 'like', "%{$industry}%");
        }

        if ($location) {
            $queryBuilder->where('target_location', 'like', "%{$location}%");
        }

        return $queryBuilder->where('store_category', 'like', "%{$query}%")
            ->orWhere('tenant_id', 'like', "%{$query}%")
            ->with('tenant')
            ->latest()
            ->paginate(20);
    }

    public function getByIndustry(string $industry): LengthAwarePaginator
    {
        return MerchantProfile::byIndustry($industry)
            ->with('tenant')
            ->latest()
            ->paginate(20);
    }

    public function getByLocation(string $country, ?string $state = null): LengthAwarePaginator
    {
        return MerchantProfile::byLocation($country, $state)
            ->with('tenant')
            ->latest()
            ->paginate(20);
    }

    public function getByCategory(string $category): LengthAwarePaginator
    {
        return MerchantProfile::byCategory($category)
            ->with('tenant')
            ->latest()
            ->paginate(20);
    }

    public function getByGrowthScore(int $minScore = 75): LengthAwarePaginator
    {
        return MerchantProfile::highGrowth()
            ->with('tenant')
            ->latest()
            ->paginate(20);
    }

    public function getByFollowers(int $minFollowers): LengthAwarePaginator
    {
        return MerchantProfile::byFollowers($minFollowers)
            ->with('tenant')
            ->latest()
            ->paginate(20);
    }

    public function getRecommendedPartners(Tenant $tenant, int $limit = 10): \Illuminate\Support\Collection
    {
        $profile = $this->findByTenant($tenant);
        if (!$profile) {
            return collect();
        }

        return MerchantProfile::whereHas('tenant', fn ($q) => $q->where('id', '!=', $tenant->id))
            ->where('store_category', $profile->store_category)
            ->where('followers', '>', $profile->followers * 0.5)
            ->orderByRaw('(ai_score + trust_score) / 2', 'desc')
            ->limit($limit)
            ->get();
    }

    public function calculateTrustScore(Tenant $tenant): float
    {
        $profile = $this->findByTenant($tenant);
        if (!$profile) {
            return 50;
        }

        return $profile->trust_score;
    }

    public function updateFromBusinessProfile(Tenant $tenant, array $businessProfileData): void
    {
        $profile = $this->findByTenant($tenant) ?? $this->createForTenant($tenant, []);

        $profile->update([
            'store_category' => $businessProfileData['business_type'] ?? 'services',
            'audience' => $businessProfileData['target_audiences'] ?? [],
            'target_location' => $businessProfileData['locations'] ?? [],
            'business_goals' => $businessProfileData['goals'] ?? [],
            'updated_at' => now(),
        ]);
    }
}