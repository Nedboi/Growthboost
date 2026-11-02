<?php

namespace App\Repositories;

use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class JointCampaignRepository
{
    public function create(array $data): JointCampaign
    {
        return JointCampaign::create($data);
    }

    public function findById(int $id): ?JointCampaign
    {
        return JointCampaign::with(['members', 'payments', 'createdBy'])->find($id);
    }

    public function update(JointCampaign $campaign, array $data): bool
    {
        return $campaign->update($data);
    }

    public function delete(JointCampaign $campaign): bool
    {
        return $campaign->delete();
    }

    public function getActiveCampaigns(): LengthAwarePaginator
    {
        return JointCampaign::byStatus('running')
            ->with(['members', 'createdBy'])
            ->latest()
            ->paginate(20);
    }

    public function getPendingCampaigns(): LengthAwarePaginator
    {
        return JointCampaign::byStatus('pending')
            ->with(['createdBy'])
            ->latest()
            ->paginate(20);
    }

    public function getFundingCampaigns(): LengthAwarePaginator
    {
        return JointCampaign::byStatus('funding')
            ->with(['members', 'createdBy'])
            ->latest()
            ->paginate(20);
    }

    public function getByIndustry(string $industry): LengthAwarePaginator
    {
        return JointCampaign::byIndustry($industry)
            ->with(['members', 'createdBy'])
            ->latest()
            ->paginate(20);
    }

    public function search(string $query): LengthAwarePaginator
    {
        return JointCampaign::where('title', 'like', "%{$query}%")
            ->orWhere('description', 'like', "%{$query}%")
            ->with(['members', 'createdBy'])
            ->latest()
            ->paginate(20);
    }

    public function getCompletedCampaigns(): LengthAwarePaginator
    {
        return JointCampaign::whereIn('campaign_status', ['completed', 'cancelled'])
            ->with(['members', 'payments'])
            ->latest()
            ->paginate(20);
    }

    public function joinCampaign(int $campaignId, int $tenantId, float $contributionAmount): JointCampaignMember
    {
        return JointCampaignMember::create([
            'campaign_id' => $campaignId,
            'tenant_id' => $tenantId,
            'payment_status' => 'pending',
            'contribution_amount' => $contributionAmount,
        ]);
    }

    public function getUserCampaigns(int $tenantId): LengthAwarePaginator
    {
        return JointCampaign::whereHas('members', fn ($q) => $q->where('tenant_id', $tenantId))
            ->with(['members', 'createdBy'])
            ->latest()
            ->paginate(20);
    }

    public function getCampaignMembers(int $campaignId): LengthAwarePaginator
    {
        return JointCampaignMember::where('campaign_id', $campaignId)
            ->with('tenant')
            ->latest()
            ->paginate(20);
    }

    public function getPaidMembers(int $campaignId): \Illuminate\Support\Collection
    {
        return JointCampaignMember::where('campaign_id', $campaignId)
            ->where('payment_status', 'paid')
            ->with('tenant')
            ->get();
    }

    public function calculateFundingProgress(int $campaignId): array
    {
        $campaign = JointCampaign::find($campaignId);
        if (!$campaign) {
            return ['percent' => 0, 'total' => 0, 'required' => 0];
        }

        $total = $campaign->getTotalContributions();
        $required = $campaign->getTotalRequired();

        return [
            'percent' => $campaign->getFundingProgress(),
            'total' => $total,
            'required' => $required,
            'is_funded' => $total >= $required,
        ];
    }

    public function initiateFunding(int $campaignId): bool
    {
        $campaign = JointCampaign::find($campaignId);
        if (!$campaign || !$campaign->isPending()) {
            return false;
        }

        return $campaign->update(['campaign_status' => 'funding']);
    }

    public function startCampaign(int $campaignId): bool
    {
        $campaign = JointCampaign::find($campaignId);
        if (!$campaign || !$campaign->isFunded()) {
            return false;
        }

        return $campaign->update(['campaign_status' => 'running']);
    }

    public function completeCampaign(int $campaignId): bool
    {
        $campaign = JointCampaign::find($campaignId);
        if (!$campaign || !$campaign->isRunning()) {
            return false;
        }

        return $campaign->update(['campaign_status' => 'completed']);
    }
}