<?php

namespace App\Repositories;

use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthPodMember;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GrowthPodRepository
{
    public function create(array $data): GrowthPod
    {
        return GrowthPod::create($data);
    }

    public function findById(int $id): ?GrowthPod
    {
        return GrowthPod::with(['members', 'posts', 'tenant'])->find($id);
    }

    public function findBySlug(string $slug): ?GrowthPod
    {
        return GrowthPod::with(['members', 'posts', 'tenant'])->where('slug', $slug)->first();
    }

    public function update(GrowthPod $pod, array $data): bool
    {
        return $pod->update($data);
    }

    public function delete(GrowthPod $pod): bool
    {
        return $pod->delete();
    }

    public function addMember(int $podId, int $userId, string $role = 'member'): GrowthPodMember
    {
        return GrowthPodMember::create([
            'pod_id' => $podId,
            'tenant_id' => auth()->user()->tenant_id,
            'user_id' => $userId,
            'role' => $role,
            'joined_at' => now(),
            'approved_at' => now(),
        ]);
    }

    public function removeMember(int $podId, int $userId): bool
    {
        return GrowthPodMember::where('pod_id', $podId)->where('user_id', $userId)->delete() > 0;
    }

    public function approveMember(int $podId, int $userId): bool
    {
        return GrowthPodMember::where('pod_id', $podId)
            ->where('user_id', $userId)
            ->update([
                'approved_at' => now(),
            ]);
    }

    public function rejectMember(int $podId, int $userId): bool
    {
        return GrowthPodMember::where('pod_id', $podId)
            ->where('user_id', $userId)
            ->update([
                'approved_at' => null,
            ]);
    }

    public function isMember(int $podId, int $userId): bool
    {
        return GrowthPodMember::where('pod_id', $podId)->where('user_id', $userId)->exists();
    }

    public function getMembers(int $podId, int $perPage = 20): LengthAwarePaginator
    {
        return GrowthPodMember::where('pod_id', $podId)
            ->with('user')
            ->latest()
            ->paginate($perPage);
    }

    public function search(string $query, ?string $industry = null, ?string $location = null): LengthAwarePaginator
    {
        $queryBuilder = GrowthPod::query();

        $queryBuilder->where('name', 'like', "%{$query}%")
            ->orWhere('description', 'like', "%{$query}%");

        if ($industry) {
            $queryBuilder->orWhere('industry', 'like', "%{$industry}%");
        }

        if ($location) {
            $queryBuilder->orWhere('country', 'like', "%{$location}%")
                ->orWhere('city', 'like', "%{$location}%");
        }

        return $queryBuilder->with('tenant')
            ->latest()
            ->paginate(20);
    }

    public function getByIndustry(string $industry, int $perPage = 20): LengthAwarePaginator
    {
        return GrowthPod::byIndustry($industry)
            ->with('tenant')
            ->latest()
            ->paginate($perPage);
    }

    public function getByLocation(string $country, ?string $state = null, ?string $city = null, int $perPage = 20): LengthAwarePaginator
    {
        return GrowthPod::byLocation($country, $state, $city)
            ->with('tenant')
            ->latest()
            ->paginate($perPage);
    }

    public function generateSlug(string $name): string
    {
        return \Illuminate\Support\Str::slug($name) . '-' . rand(1000, 9999);
    }

    public function incrementMemberCount(int $podId): void
    {
        GrowthPod::where('id', $podId)->decrement('member_count');
    }

    public function decrementMemberCount(int $podId): void
    {
        GrowthPod::where('id', $podId)->increment('member_count');
    }
}