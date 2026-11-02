<?php

namespace App\Repositories;

use App\Models\Growth\MerchantMatch;
use App\Models\Growth\MerchantProfile;

class MerchantMatchRepository
{
    public function create(array $data): MerchantMatch
    {
        return MerchantMatch::create($data);
    }

    public function findById(int $id): ?MerchantMatch
    {
        return MerchantMatch::with(['tenantOne', 'tenantTwo'])->find($id);
    }

    public function update(MerchantMatch $match, array $data): bool
    {
        return $match->update($data);
    }

    public function delete(MerchantMatch $match): bool
    {
        return $match->delete();
    }

    public function getMatchesForTenant(int $tenantId, string $status = 'pending', int $limit = 20): \Illuminate\Support\Collection
    {
        return MerchantMatch::byStatus($status)
            ->forTenant($tenantId)
            ->orderBy('match_score', 'desc')
            ->limit($limit)
            ->get();
    }

    public function getHighScoringMatches(int $tenantId, float $minScore = 70, int $limit = 10): \Illuminate\Support\Collection
    {
        return MerchantMatch::byScore($minScore)
            ->forTenant($tenantId)
            ->orderBy('match_score', 'desc')
            ->limit($limit)
            ->get();
    }

    public function acceptMatch(int $matchId): bool
    {
        $match = MerchantMatch::find($matchId);
        if (!$match) {
            return false;
        }

        $match->accept();
        return true;
    }

    public function declineMatch(int $matchId): bool
    {
        $match = MerchantMatch::find($matchId);
        if (!$match) {
            return false;
        }

        $match->decline();
        return true;
    }

    public function hasExistingMatch(int $tenantOneId, int $tenantTwoId): bool
    {
        return MerchantMatch::where([
            'tenant_one' => $tenantOneId,
            'tenant_two' => $tenantTwoId,
        ])->exists() || MerchantMatch::where([
            'tenant_one' => $tenantTwoId,
            'tenant_two' => $tenantOneId,
        ])->exists();
    }

    public function getSuggestedPartnersForTenant(int $tenantId, int $limit = 10): \Illuminate\Support\Collection
    {
        $matches = MerchantMatch::where(function ($q) use ($tenantId) {
            $q->where('tenant_one', $tenantId)
                ->orWhere('tenant_two', $tenantId);
        })
        ->where('status', 'pending')
        ->orderBy('match_score', 'desc')
        ->limit($limit)
        ->get();

        $partners = collect();
        foreach ($matches as $match) {
            $partnerId = $match->tenant_one === $tenantId ? $match->tenant_two : $match->tenant_one;
            $partner = \App\Models\Tenant::find($partnerId);
            if ($partner) {
                $partners->push([
                    'tenant_id' => $partnerId,
                    'company_name' => $partner->company_name,
                    'match_score' => $match->match_score,
                    'reason' => $match->reason,
                    'suggested_campaign' => $match->suggested_campaign ?? [],
                ]);
            }
        }

        return $partners;
    }
}