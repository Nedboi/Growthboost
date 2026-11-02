<?php

namespace App\Repositories;

use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class CommunityRepository
{
    public function create(int $tenantId, int $userId, array $data): Community
    {
        return Community::create(array_merge($data, [
            'tenant_id' => $tenantId,
            'created_by' => $userId,
        ]));
    }

    public function findById(int $id): ?Community
    {
        return Community::find($id);
    }

    public function update(Community $community, array $data): bool
    {
        return $community->update($data);
    }

    public function delete(Community $community): bool
    {
        return $community->delete();
    }

    public function paginateByTenant(int $tenantId, int $perPage = 15): LengthAwarePaginator
    {
        return Community::where('tenant_id', $tenantId)->latest()->paginate($perPage);
    }

    public function findPublic(): LengthAwarePaginator
    {
        return Community::public()->latest()->paginate(15);
    }

    public function addMember(Community $community, User $user, string $role = 'member'): CommunityMember
    {
        return CommunityMember::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'role' => $role,
            'status' => $community->requires_approval ? CommunityMember::STATUS_PENDING : CommunityMember::STATUS_APPROVED,
            'joined_at' => now(),
            'approved_at' => $community->requires_approval ? null : now(),
        ]);
    }

    public function removeMember(Community $community, User $user): bool
    {
        return CommunityMember::where('community_id', $community->id)
            ->where('user_id', $user->id)
            ->delete() > 0;
    }

    public function approveMember(CommunityMember $member): bool
    {
        return $member->update([
            'status' => CommunityMember::STATUS_APPROVED,
            'approved_at' => now(),
        ]);
    }

    public function sharePost(Community $community, User $user, int $socialPostId, array $data = []): CommunityPost
    {
        return CommunityPost::create(array_merge($data, [
            'community_id' => $community->id,
            'user_id' => $user->id,
            'social_post_id' => $socialPostId,
            'status' => 'approved',
            'shared_at' => now(),
        ]));
    }
}
