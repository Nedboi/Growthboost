<?php

namespace App\Repositories;

use App\Models\BusinessProfile;
use App\Models\Tenant;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class BusinessProfileRepository
{
    public function createForTenant(Tenant $tenant, array $data): BusinessProfile
    {
        return $tenant->businessProfiles()->create($data);
    }

    public function findByTenant(Tenant $tenant): ?BusinessProfile
    {
        return BusinessProfile::where('tenant_id', $tenant->id)->first();
    }

    public function findById(int $id): ?BusinessProfile
    {
        return BusinessProfile::with([
            'goals',
            'locations',
            'socialAccounts',
            'aiPreferences',
            'brandProfile',
            'contactSettings',
            'whatsappSettings',
        ])->find($id);
    }

    public function update(BusinessProfile $profile, array $data): bool
    {
        return $profile->update($data);
    }

    public function delete(BusinessProfile $profile): bool
    {
        return $profile->delete();
    }

    public function completeProfile(BusinessProfile $profile): bool
    {
        return $profile->update([
            'profile_completed_at' => now(),
            'health_score' => $this->calculateHealthScore($profile),
        ]);
    }

    public function calculateHealthScore(BusinessProfile $profile): string
    {
        $score = 50;

        if ($profile->business_name) $score += 5;
        if ($profile->business_description) $score += 5;
        if ($profile->logo_path) $score += 5;
        if ($profile->target_audiences) $score += 5;
        if ($profile->brand_personality) $score += 5;
        if ($profile->goals()->exists()) $score += 5;
        if ($profile->locations()->exists()) $score += 5;
        if ($profile->socialAccounts()->where('is_connected', true)->exists()) $score += 5;
        if ($profile->aiPreferences) $score += 10;
        if ($profile->competitor_profiles) $score += 5;
        if ($profile->hashtag_library) $score += 5;
        if ($profile->content_strategy) $score += 5;

        return (string) min(100, $score);
    }

    public function existsForTenant(Tenant $tenant): bool
    {
        return BusinessProfile::where('tenant_id', $tenant->id)->exists();
    }

    public function paginateForAdmin(int $perPage = 15): LengthAwarePaginator
    {
        return BusinessProfile::with('tenant')
            ->latest()
            ->paginate($perPage);
    }

    public function search(string $query): LengthAwarePaginator
    {
        return BusinessProfile::where('business_name', 'like', "%{$query}%")
            ->orWhere('business_type', 'like', "%{$query}%")
            ->latest()
            ->paginate(15);
    }

    public function generateSlug(string $name): string
    {
        return \Illuminate\Support\Str::slug($name);
    }
}