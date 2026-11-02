<?php namespace App\Policies;

use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\User;

class PodPolicy
{
    public function view(?User $user, Community $pod): bool
    {
        if (($pod->status ?? 'active') === 'archived') return false;
        $vis = $pod->visibility ?? ($pod->is_public ? 'public' : 'private');
        if ($vis === 'public') return true;
        if (!$user) return false;
        return $pod->members()->where('user_id', $user->id)->where('status', CommunityMember::STATUS_APPROVED)->exists();
    }
    public function join(User $user, Community $pod): bool
    {
        if (($pod->status ?? Community::STATUS_ACTIVE) !== Community::STATUS_ACTIVE) return false;
        // A rejected request may be submitted again; only an active or
        // pending membership blocks a new join.
        if ($pod->members()->where('user_id', $user->id)->whereIn('status', [CommunityMember::STATUS_APPROVED, CommunityMember::STATUS_PENDING])->exists()) return false;
        $policy = $pod->join_policy ?? 'open';
        if ($policy === 'invitation') return false;
        if ($pod->member_limit && $pod->approvedMembers()->count() >= (int) $pod->member_limit) return false;
        return true;
    }
    public function moderate(User $user, Community $pod): bool
    {
        return $pod->members()->where('user_id', $user->id)->where('status', CommunityMember::STATUS_APPROVED)->whereIn('role', ['owner','admin','moderator'])->exists();
    }
}