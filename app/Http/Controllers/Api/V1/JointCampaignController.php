<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use App\Models\Growth\CampaignPayment;
use Illuminate\Http\Request;

class JointCampaignController extends Controller
{
    public function index(Request $request)
    {
        $tenant = app('tenant');

        $query = JointCampaign::query();

        if ($request->filled('status')) {
            $query->byStatus($request->input('status'));
        }

        if ($request->filled('type')) {
            $query->byArtistType($request->input('type'));
        }

        if ($request->filled('industry')) {
            $query->byIndustry($request->input('industry'));
        }

        if ($request->filled('my_campaigns')) {
            $query->whereHas('members', fn ($q) => $q->where('tenant_id', $tenant->id));
        }

        $campaigns = $query->with(['members.tenant', 'payments', 'createdBy'])
            ->latest()
            ->paginate($request->input('per_page', 20));

        return response()->json($campaigns);
    }

    public function store(Request $request)
    {
        $tenant = app('tenant');
        $user = auth()->user();

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'campaign_type' => 'required|in:audience_exchange,cross_promotion,bundle,affiliate,joint_marketing,co_branded',
            'industry' => 'required|string|max:100',
            'budget_per_business' => 'required|numeric|min:0',
            'minimum_businesses' => 'required|integer|min:2',
            'maximum_businesses' => 'required|integer|min:2',
            'platforms' => 'nullable|array',
            'schedule' => 'nullable|array',
            'success_criteria' => 'nullable|string',
            'currency' => 'sometimes|in:USD,EUR,NGN,GHS',
        ]);

        $campaign = JointCampaign::create(array_merge($validated, [
            'created_by' => $user->id,
            'campaign_status' => 'pending',
        ]));

        event(new \App\Events\Growth\CampaignCreated($campaign, $user));

        return response()->json($campaign->load(['createdBy']), 201);
    }

    public function show(JointCampaign $campaign)
    {
        return response()->json($campaign->load(['members.tenant', 'payments', 'createdBy']));
    }

    public function update(Request $request, JointCampaign $campaign)
    {
        $user = auth()->user();

        if ($campaign->created_by !== $user->id && !$user->hasRole('admin')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'description' => 'sometimes|nullable|string',
            'campaign_type' => 'sometimes|in:audience_exchange,cross_promotion,bundle,affiliate,joint_marketing,co_branded',
            'industry' => 'sometimes|string|max:100',
            'budget_per_business' => 'sometimes|numeric|min:0',
            'minimum_businesses' => 'sometimes|integer|min:2',
            'maximum_businesses' => 'sometimes|integer|min:2',
            'platforms' => 'sometimes|nullable|array',
            'schedule' => 'sometimes|nullable|array',
        ]);

        $campaign->update($validated);

        return response()->json($campaign);
    }

    public function destroy(JointCampaign $campaign)
    {
        $user = auth()->user();

        if ($campaign->created_by !== $user->id && !$user->hasRole('admin')) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $campaign->update(['campaign_status' => 'cancelled']);

        return response()->json(['message' => 'Campaign cancelled successfully']);
    }

    public function join(Request $request, JointCampaign $campaign)
    {
        $tenant = app('tenant');

        $validated = $request->validate([
            'contribution_amount' => 'sometimes|numeric|min:0',
        ]);

        if (in_array($campaign->campaign_status, ['completed', 'cancelled', 'failed'])) {
            return response()->json(['message' => 'Campaign is not accepting members'], 400);
        }

        $existing = JointCampaignMember::where('campaign_id', $campaign->id)
            ->where('tenant_id', $tenant->id)
            ->first();

        if ($existing) {
            return response()->json(['message' => 'Already joined this campaign'], 400);
        }

        $member = JointCampaignMember::create([
            'campaign_id' => $campaign->id,
            'tenant_id' => $tenant->id,
            'payment_status' => 'pending',
            'contribution_amount' => $validated['contribution_amount'] ?? $campaign->budget_per_business,
        ]);

        event(new \App\Events\Growth\CampaignMemberAdded($campaign, $member));

        return response()->json([
            'message' => 'Successfully joined campaign',
            'member' => $member,
        ], 201);
    }

    public function leave(JointCampaign $campaign)
    {
        $tenant = app('tenant');

        $member = JointCampaignMember::where('campaign_id', $campaign->id)
            ->where('tenant_id', $tenant->id)
            ->first();

        if (!$member) {
            return response()->json(['message' => 'Not a member of this campaign'], 400);
        }

        if (!in_array($campaign->campaign_status, ['pending', 'funding'])) {
            return response()->json(['message' => 'Cannot leave an active campaign'], 400);
        }

        $member->delete();

        return response()->json(['message' => 'Successfully left campaign']);
    }

    public function members(JointCampaign $campaign)
    {
        $members = $campaign->members()->with('tenant')->paginate(20);

        return response()->json($members);
    }

    public function payments(JointCampaign $campaign)
    {
        $payments = $campaign->payments()->with('tenant')->paginate(20);

        return response()->json($payments);
    }

    public function progress(JointCampaign $campaign)
    {
        $tenant = app('tenant');

        $member = JointCampaignMember::where('campaign_id', $campaign->id)
            ->where('tenant_id', $tenant->id)
            ->first();

        return response()->json([
            'campaign' => $campaign,
            'member' => $member,
            'funding_progress' => $campaign->getFundingProgress(),
            'total_contributions' => $campaign->getTotalContributions(),
            'total_required' => $campaign->getTotalRequired(),
            'member_count' => $campaign->members()->count(),
            'paid_count' => $campaign->members()->where('payment_status', 'paid')->count(),
        ]);
    }

    public function initiatePayment(Request $request, JointCampaign $campaign)
    {
        $tenant = app('tenant');

        $validated = $request->validate([
            'payment_method' => 'required|string',
            'amount' => 'sometimes|numeric|min:0',
        ]);

        $payment = CampaignPayment::create([
            'campaign_id' => $campaign->id,
            'tenant_id' => $tenant->id,
            'amount' => $validated['amount'] ?? $campaign->budget_per_business,
            'payment_method' => $validated['payment_method'],
            'status' => 'pending',
        ]);

        event(new \App\Events\Growth\PaymentInitiated($campaign, $tenant, $payment));

        return response()->json([
            'message' => 'Payment initiated successfully',
            'payment' => $payment,
            'client_secret' => 'payment_' . $payment->id . '_secret',
        ], 201);
    }

    public function confirmPayment(Request $request, CampaignPayment $payment)
    {
        $validated = $request->validate([
            'payment_reference' => 'required|string',
        ]);

        $payment->markAsCompleted($validated['payment_reference']);

        $campaign = JointCampaign::find($payment->campaign_id);
        if ($campaign && $campaign->isFunded()) {
            $campaign->update(['campaign_status' => 'running']);
            event(new \App\Events\Growth\CampaignStarted($campaign));
        }

        return response()->json([
            'message' => 'Payment confirmed successfully',
            'payment' => $payment,
        ]);
    }

    public function optimize(Request $request, JointCampaign $campaign)
    {
        $validated = $request->validate([
            'optimization_type' => 'required|in:budget,schedule,platform,content,hashtag',
        ]);

        switch ($validated['optimization_type']) {
            case 'budget':
                return response()->json($this->optimizeBudget($campaign));
            case 'schedule':
                return response()->json($this->optimizeSchedule($campaign));
            case 'platform':
                return response()->json($this->optimizePlatforms($campaign));
            case 'content':
                return response()->json($this->optimizeContent($campaign));
            case 'hashtag':
                return response()->json($this->optimizeHashtags($campaign));
        }

        return response()->json(['message' => 'Invalid optimization type'], 400);
    }

    protected function optimizeBudget(JointCampaign $campaign): array
    {
        $totalBudget = $campaign->budget_per_business * $campaign->minimum_businesses;

        return [
            'current_budget' => $totalBudget,
            'recommended_budget' => $totalBudget * 1.2,
            'suggested_increase' => $totalBudget * 0.2,
            'optimization_reason' => 'Increased budget improves reach and conversion probability',
        ];
    }

    protected function optimizeSchedule(JointCampaign $campaign): array
    {
        return [
            'optimal_start_time' => '9:00 AM',
            'optimal_end_time' => '5:00 PM',
            'recommended_days' => 14,
            'peak_hours' => ['9:00 AM', '12:00 PM', '3:00 PM', '7:00 PM'],
            'posting_frequency' => 'daily',
        ];
    }

    protected function optimizePlatforms(JointCampaign $campaign): array
    {
        return [
            'recommended_platforms' => ['instagram', 'facebook', 'tiktok'],
            'primary_platform' => 'instagram',
            'secondary_platforms' => ['facebook', 'tiktok'],
            'platform_rationale' => 'High engagement rates for joint marketing',
        ];
    }

    protected function optimizeContent(JointCampaign $campaign): array
    {
        return [
            'post_count' => 14,
            'post_types' => ['introduction', 'behind_the_scenes', 'product_showcase', 'user_testimonial', 'call_to_action', 'summary'],
            'content_strategy' => 'Balanced mix of promotional and community-building content',
        ];
    }

    protected function optimizeHashtags(JointCampaign $campaign): array
    {
        return [
            'primary_hashtags' => ['#GrowthBoost', '#BusinessCollaboration', '#' . $campaign->industry],
            'secondary_hashtags' => ['#SmallBusiness', '#EntrepreneurLife', '#Collab', '#TagAFriend'],
            'total_hashtags' => 8,
        ];
    }
}