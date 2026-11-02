<?php

namespace App\Services\Growth;

use App\Models\Growth\CampaignPayment;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use App\Models\Tenant;
use Illuminate\Support\Facades\Log;

class CampaignPaymentService
{
    protected const PAYMENT_METHODS = ['manual', 'stripe', 'paystack', 'flutterwave', 'paypal'];

    public function processPayment(int $campaignId, Tenant $tenant, array $paymentData): CampaignPayment
    {
        $campaign = JointCampaign::find($campaignId);
        if (!$campaign) {
            throw new \Exception('Campaign not found');
        }

        $member = JointCampaignMember::where('campaign_id', $campaignId)
            ->where('tenant_id', $tenant->id)
            ->first();

        if (!$member) {
            throw new \Exception('Member not found for this campaign');
        }

        return DB::transaction(function () use ($campaign, $member, $paymentData) {
            $payment = CampaignPayment::create([
                'campaign_id' => $campaignId,
                'tenant_id' => $tenant->id,
                'amount' => $paymentData['amount'],
                'payment_method' => $paymentData['method'],
                'payment_details' => $paymentData['details'] ?? [],
                'status' => 'pending',
            ]);

            $member->update(['payment_status' => 'pending']);

            event(new \App\Events\Growth\PaymentInitiated($campaign, $tenant, $payment));

            return $payment;
        });
    }

    public function confirmPayment(int $paymentId, string $reference): bool
    {
        $payment = CampaignPayment::find($paymentId);
        if (!$payment) {
            return false;
        }

        return DB::transaction(function () use ($payment, $reference) {
            $payment->markAsCompleted($reference);

            $member = JointCampaignMember::where('campaign_id', $payment->campaign_id)
                ->where('tenant_id', $payment->tenant_id)
                ->first();

            if ($member) {
                $member->markAsPaid($reference, $payment->amount);
            }

            $campaign = JointCampaign::find($payment->campaign_id);
            if ($campaign && $campaign->isFunded()) {
                $campaign->update(['campaign_status' => 'running']);
                event(new \App\Events\Growth\CampaignStarted($campaign));
            }

            event(new \App\Events\Growth\PaymentCompleted($campaign, $payment->tenant, $payment));

            return true;
        });
    }

    public function failPayment(int $paymentId, string $reason): bool
    {
        $payment = CampaignPayment::find($paymentId);
        if (!$payment) {
            return false;
        }

        return DB::transaction(function () use ($payment, $reason) {
            $payment->markAsFailed($reason);

            $member = JointCampaignMember::where('campaign_id', $payment->campaign_id)
                ->where('tenant_id', $payment->tenant_id)
                ->first();

            if ($member) {
                $member->markAsFailed($reason);
            }

            event(new \App\Events\Growth\PaymentFailed($payment->campaign, $payment->tenant, $payment));

            return true;
        });
    }

    public function refundPayment(int $paymentId): bool
    {
        $payment = CampaignPayment::find($paymentId);
        if (!$payment || !$payment->isCompleted()) {
            return false;
        }

        return DB::transaction(function () use ($payment) {
            $payment->refund();

            $campaign = JointCampaign::find($payment->campaign_id);
            $campaign->update(['campaign_status' => 'cancelled']);

            event(new \App\Events\Growth\PaymentRefunded($campaign, $payment->tenant, $payment));

            return true;
        });
    }

    public function getPaymentStatus(int $campaignId, int $tenantId): array
    {
        $campaign = JointCampaign::find($campaignId);
        $member = JointCampaignMember::where('campaign_id', $campaignId)
            ->where('tenant_id', $tenantId)
            ->first();

        $payment = CampaignPayment::where('campaign_id', $campaignId)
            ->where('tenant_id', $tenantId)
            ->first();

        return [
            'campaign' => $campaign,
            'member' => $member,
            'payment' => $payment,
            'is_paid' => $member?->isPaid() ?? false,
            'is_funded' => $campaign?->isFunded() ?? false,
        ];
    }

    public function getPaymentsForCampaign(int $campaignId): \Illuminate\Support\Collection
    {
        return CampaignPayment::where('campaign_id', $campaignId)
            ->with('tenant')
            ->get();
    }

    public function getPaymentsForUser(int $tenantId): \Illuminate\Support\Collection
    {
        return CampaignPayment::where('tenant_id', $tenantId)
            ->with('campaign')
            ->latest()
            ->get();
    }

    public function getPaymentStats(int $tenantId): array
    {
        $payments = CampaignPayment::where('tenant_id', $tenantId)->get();

        return [
            'total_payments' => $payments->count(),
            'total_amount' => $payments->sum('amount'),
            'completed_payments' => $payments->where('status', 'completed')->count(),
            'failed_payments' => $payments->where('status', 'failed')->count(),
            'pending_payments' => $payments->where('status', 'pending')->count(),
            'refunded_payments' => $payments->where('status', 'refunded')->count(),
        ];
    }

    public function initiatePayment(JointCampaign $campaign, Tenant $tenant, float $amount): CampaignPayment
    {
        $member = JointCampaignMember::where('campaign_id', $campaign->id)
            ->where('tenant_id', $tenant->id)
            ->first();

        if (!$member) {
            $member = JointCampaignMember::create([
                'campaign_id' => $campaign->id,
                'tenant_id' => $tenant->id,
                'contribution_amount' => $amount,
            ]);
        }

        return $this->processPayment($campaign->id, $tenant, [
            'amount' => $amount,
            'method' => 'manual',
            'details' => [
                'currency' => $campaign->currency ?? 'USD',
            ],
        ]);
    }
}