<?php

namespace App\Repositories;

use App\Models\Growth\TrustScore;
use App\Models\Tenant;

class TrustScoreRepository
{
    public function createForTenant(Tenant $tenant, array $data = []): TrustScore
    {
        return TrustScore::create(array_merge([
            'total_rank' => 1,
            'response_rate_score' => 0,
            'payment_history_score' => 0,
            'collaboration_score' => 0,
            'content_quality_score' => 0,
            'overall_score' => 50,
            'calculated_at' => now(),
        ], $data));
    }

    public function findByTenant(Tenant $tenant): ?TrustScore
    {
        return TrustScore::where('tenant_id', $tenant->id)->first();
    }

    public function findById(int $id): ?TrustScore
    {
        return TrustScore::with('tenant')->find($id);
    }

    public function update(TrustScore $score, array $data): bool
    {
        return $score->update($data);
    }

    public function delete(TrustScore $score): bool
    {
        return $score->delete();
    }

    public function existsForTenant(Tenant $tenant): bool
    {
        return TrustScore::where('tenant_id', $tenant->id)->exists();
    }

    public function getTopPartners(int $limit = 10): \Illuminate\Support\Collection
    {
        return TrustScore::byScore(70)
            ->byRank(100)
            ->orderBy('overall_score', 'desc')
            ->limit($limit)
            ->get();
    }

    public function getVerifiedPartners(int $limit = 20): \Illuminate\Support\Collection
    {
        return TrustScore::verified()
            ->orderBy('overall_score', 'desc')
            ->limit($limit)
            ->get();
    }

    public function updateComponent(Tenant $tenant, string $component, int $score): TrustScore
    {
        $trustScore = $this->findByTenant($tenant) ?? $this->createForTenant($tenant);

        $trustScore->updateScore($component, $score);
        return $trustScore->refresh();
    }

    public function recalculateScore(Tenant $tenant): TrustScore
    {
        $trustScore = $this->findByTenant($tenant) ?? $this->createForTenant($tenant);

        $responseRate = $this->calculateResponseRateScore($tenant);
        $paymentHistory = $this->calculatePaymentHistoryScore($tenant);
        $collaboration = $this->calculateCollaborationScore($tenant);
        $contentQuality = $this->calculateContentQualityScore($tenant);

        $trustScore->update([
            'response_rate_score' => $responseRate,
            'payment_history_score' => $paymentHistory,
            'collaboration_score' => $collaboration,
            'content_quality_score' => $contentQuality,
        ]);

        $trustScore->calculateScore();
        return $trustScore->refresh();
    }

    protected function calculateResponseRateScore(Tenant $tenant): int
    {
        $partnerships = \App\Models\Growth\GrowthExchangeRequest::where('status', 'completed')
            ->where('tenant_one', $tenant->id)
            ->orWhere('tenant_two', $tenant->id)
            ->count();

        $responses = \App\Models\Growth\GrowthExchangeRequest::where('status', 'accepted')
            ->where(function ($q) use ($tenant) {
                $q->where('tenant_one', $tenant->id)
                    ->orWhere('tenant_two', $tenant->id);
            })
            ->count();

        if ($partnerships === 0) {
            return 50;
        }

        return min(100, ($responses / $partnerships) * 100);
    }

    protected function calculatePaymentHistoryScore(Tenant $tenant): int
    {
        $payments = \App\Models\Growth\CampaignPayment::where('tenant_id', $tenant->id)
            ->get();

        if ($payments->isEmpty()) {
            return 50;
        }

        $completed = $payments->where('status', 'completed')->count();
        $total = $payments->count();

        return min(100, ($completed / $total) * 100);
    }

    protected function calculateCollaborationScore(Tenant $tenant): int
    {
        $memberships = \App\Models\Growth\JointCampaignMember::where('tenant_id', $tenant->id)
            ->where('payment_status', 'paid')
            ->count();

        return min(100, $memberships * 10);
    }

    protected function calculateContentQualityScore(Tenant $tenant): int
    {
        $posts = \App\Models\Growth\GrowthPost::where('tenant_id', $tenant->id)
            ->where('status', 'published')
            ->get();

        if ($posts->isEmpty()) {
            return 50;
        }

        $avgLikes = $posts->avg('likes');
        $avgComments = $posts->avg('comments');

        return min(100, ($avgLikes * 2) + $avgComments);
    }

    public function rankPartners(): void
    {
        $scores = TrustScore::orderBy('overall_score', 'desc')
            ->get();

        foreach ($scores as $index => $score) {
            $score->update(['total_rank' => $index + 1]);
        }
    }

    public function verifyPartner(Tenant $tenant): bool
    {
        $trustScore = $this->findByTenant($tenant);
        if (!$trustScore || !$trustScore->isVerified()) {
            return false;
        }

        return true;
    }
}