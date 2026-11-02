<?php

namespace App\Policies\Growth;

use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthPost;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use App\Models\Growth\GrowthExchangeRequest;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class GrowthPolicy
{
    use HandlesAuthorization;

    public function viewAny(User $user): bool
    {
        return $user->tenant_id !== null;
    }

    public function view(User $user, GrowthPod $pod): bool
    {
        if ($pod->visibility === GrowthPod::VISIBILITY_PUBLIC) {
            return true;
        }

        return $pod->members()->where('user_id', $user->id)->exists();
    }

    public function create(User $user): bool
    {
        return $user->tenant_id !== null;
    }

    public function update(User $user, GrowthPod $pod): bool
    {
        return $pod->created_by === $user->id ||
            $user->hasRole('admin') ||
            $pod->members()->where('user_id', $user->id)
                ->where('role', 'owner')
                ->exists();
    }

    public function delete(User $user, GrowthPod $pod): bool
    {
        return $pod->created_by === $user->id ||
            $user->hasRole('admin');
    }

    public function join(User $user, GrowthPod $pod): bool
    {
        if ($pod->visibility === GrowthPod::VISIBILITY_PRIVATE) {
            return $pod->members()->where('user_id', $user->id)->exists();
        }

        return true;
    }

    public function leave(User $user, GrowthPod $pod): bool
    {
        return $pod->members()->where('user_id', $user->id)->exists();
    }

    public function moderate(User $user, GrowthPod $pod): bool
    {
        return $pod->created_by === $user->id ||
            $pod->members()->where('user_id', $user->id)
                ->whereIn('role', ['owner', 'admin', 'moderator'])
                ->exists();
    }

    public function viewPost(User $user, GrowthPost $post): bool
    {
        if ($post->visibility === GrowthPost::VISIBILITY_PUBLIC) {
            return true;
        }

        if ($post->visibility === GrowthPost::VISIBILITY_MEMBERS_ONLY) {
            return $post->pod->members()->where('user_id', $user->id)->exists();
        }

        return $post->tenant_id === $user->tenant_id;
    }

    public function createPost(User $user, GrowthPod $pod): bool
    {
        return $pod->members()->where('user_id', $user->id)->exists();
    }

    public function updatePost(User $user, GrowthPost $post): bool
    {
        return $post->tenant_id === $user->tenant_id;
    }

    public function deletePost(User $user, GrowthPost $post): bool
    {
        return $post->tenant_id === $user->tenant_id ||
            optional($post->pod)->created_by === $user->id;
    }

    public function likePost(User $user, GrowthPost $post): bool
    {
        return $user->tenant_id !== null;
    }

    public function commentPost(User $user, GrowthPost $post): bool
    {
        return $user->tenant_id !== null;
    }

    public function sharePost(User $user, GrowthPost $post): bool
    {
        return $user->tenant_id !== null;
    }

    public function viewCampaign(User $user, JointCampaign $campaign): bool
    {
        return true;
    }

    public function createCampaign(User $user): bool
    {
        return $user->tenant_id !== null;
    }

    public function updateCampaign(User $user, JointCampaign $campaign): bool
    {
        return $campaign->created_by === $user->id ||
            $user->hasRole('admin');
    }

    public function deleteCampaign(User $user, JointCampaign $campaign): bool
    {
        return $campaign->created_by === $user->id ||
            $user->hasRole('admin');
    }

    public function joinCampaign(User $user, JointCampaign $campaign): bool
    {
        if (in_array($campaign->campaign_status, ['completed', 'cancelled', 'failed'])) {
            return false;
        }

        return $user->tenant_id !== null;
    }

    public function viewCampaignMembers(User $user, JointCampaign $campaign): bool
    {
        return $campaign->created_by === $user->id ||
            $campaign->members()->where('tenant_id', $user->tenant_id)->exists() ||
            $user->hasRole('admin');
    }

    public function approveCampaignMember(User $user, JointCampaignMember $member): bool
    {
        $campaign = JointCampaign::find($member->campaign_id);

        return $campaign && ($campaign->created_by === $user->id || $user->hasRole('admin'));
    }

    public function viewExchangeRequest(User $user, GrowthExchangeRequest $request): bool
    {
        return $request->tenant_one === $user->tenant_id ||
            $request->tenant_two === $user->tenant_id;
    }

    public function createExchangeRequest(User $user): bool
    {
        return $user->tenant_id !== null;
    }

    public function respondToExchangeRequest(User $user, GrowthExchangeRequest $request): bool
    {
        $tenantId = $user->tenant_id;

        return $request->tenant_two === $tenantId ||
            ($request->tenant_one === $tenantId && $request->status === 'pending');
    }

    public function cancelExchangeRequest(User $user, GrowthExchangeRequest $request): bool
    {
        return $request->requested_by === $user->id;
    }

    public function viewTrustScores(User $user): bool
    {
        return $user->hasRole('admin') || $user->tenant_id !== null;
    }
}