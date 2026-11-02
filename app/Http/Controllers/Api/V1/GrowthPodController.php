<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthExchangeRequest;
use App\Models\Growth\GrowthPost;
use App\Models\Growth\GrowthPodMember;
use App\Models\Growth\GrowthPostComment;
use App\Models\Growth\GrowthPostLike;
use App\Policies\Growth\GrowthPolicy;
use Illuminate\Http\Request;

class GrowthPodController extends Controller
{
    protected GrowthPolicy $policy;

    public function __construct(GrowthPolicy $policy)
    {
        $this->policy = $policy;
    }

    public function index(Request $request)
    {
        $tenant = app('tenant');

        $query = GrowthPod::where('tenant_id', '!=', $tenant->id);

        if ($request->filled('industry')) {
            $query->byIndustry($request->input('industry'));
        }

        if ($request->filled('location')) {
            $query->byLocation($request->input('location'));
        }

        if ($request->filled('visibility')) {
            $query->where('visibility', $request->input('visibility'));
        }

        $pods = $query->with('tenant')
            ->withCount('members')
            ->latest()
            ->paginate($request->input('per_page', 20));

        return response()->json($pods);
    }

    public function store(Request $request)
    {
        $tenant = app('tenant');
        $user = auth()->user();

        $this->policy->create($user);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'description' => 'nullable|string',
            'industry' => 'required|string|max:100',
            'country' => 'required|string|max:100',
            'state' => 'nullable|string|max:100',
            'city' => 'nullable|string|max:100',
            'visibility' => 'required|in:public,private,hidden',
            'banner' => 'nullable|image|max:5120',
            'icon' => 'nullable|image|max:1024',
        ]);

        $validated['slug'] = \Illuminate\Support\Str::slug($request->name) . '-' . uniqid();
        $validated['tenant_id'] = $tenant->id;
        $validated['created_by'] = $user->id;
        $validated['member_count'] = 1;

        $pod = GrowthPod::create($validated);

        $pod->members()->create([
            'tenant_id' => $tenant->id,
            'user_id' => $user->id,
            'role' => 'owner',
            'joined_at' => now(),
            'approved_at' => now(),
        ]);

        return response()->json($pod->load('members', 'tenant'), 201);
    }

    public function show(GrowthPod $pod)
    {
        $tenant = app('tenant');
        $user = auth()->user();

        if (!$this->policy->view($user, $pod)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        return response()->json($pod->load(['members.user', 'posts', 'tenant']));
    }

    public function update(Request $request, GrowthPod $pod)
    {
        $user = auth()->user();

        if (!$this->policy->update($user, $pod)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'description' => 'nullable|string',
            'industry' => 'sometimes|string|max:100',
            'country' => 'sometimes|string|max:100',
            'state' => 'sometimes|nullable|string|max:100',
            'city' => 'sometimes|nullable|string|max:100',
            'visibility' => 'sometimes|in:public,private,hidden',
        ]);

        if ($request->has('name')) {
            $validated['slug'] = \Illuminate\Support\Str::slug($request->name) . '-' . uniqid();
        }

        $pod->update($validated);

        return response()->json($pod);
    }

    public function destroy(GrowthPod $pod)
    {
        $user = auth()->user();

        if (!$this->policy->delete($user, $pod)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $pod->delete();

        return response()->json(['message' => 'Pod deleted successfully']);
    }

    public function join(GrowthPod $pod)
    {
        $user = auth()->user();

        if (!$this->policy->join($user, $pod)) {
            return response()->json(['message' => 'Cannot join this pod'], 403);
        }

        if ($pod->visibility === 'private') {
            return response()->json([
                'message' => 'Member request sent. Owner needs to approve.',
                'status' => 'pending'
            ]);
        }

        $existing = $pod->members()->where('tenant_id', $user->tenant_id)->first();

        if ($existing) {
            return response()->json(['message' => 'Already a member'], 400);
        }

        $member = $pod->members()->create([
            'tenant_id' => $user->tenant_id,
            'user_id' => $user->id,
            'role' => 'member',
            'joined_at' => now(),
            'approved_at' => now(),
        ]);

        $pod->increment('member_count');

        event(new \App\Events\Growth\PodMemberAdded($pod, $user));

        return response()->json([
            'message' => 'Successfully joined pod',
            'member' => $member,
        ], 201);
    }

    public function leave(GrowthPod $pod)
    {
        $user = auth()->user();

        if (!$this->policy->leave($user, $pod)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $pod->members()->where('tenant_id', $user->tenant_id)->delete();
        $pod->decrement('member_count');

        return response()->json(['message' => 'Successfully left pod']);
    }

    public function members(GrowthPod $pod, Request $request)
    {
        $user = auth()->user();

        if (!$this->policy->view($user, $pod)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $members = $pod->members()->with('user')->paginate($request->input('per_page', 20));

        return response()->json($members);
    }

    public function posts(GrowthPod $pod, Request $request)
    {
        $user = auth()->user();

        if (!$this->policy->view($user, $pod)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $posts = $pod->posts()->published()
            ->with(['tenant', 'product', 'likes', 'comments'])
            ->latest()
            ->paginate($request->input('per_page', 20));

        return response()->json($posts);
    }

    public function moderate(Request $request, GrowthPod $pod)
    {
        $user = auth()->user();

        if (!$this->policy->moderate($user, $pod)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'action' => 'required|in:approve_member,reject_member',
            'member_id' => 'required|exists:growth_pod_members,id',
        ]);

        $member = GrowthPodMember::find($validated['member_id']);

        if (!$member || $member->pod_id !== $pod->id) {
            return response()->json(['message' => 'Member not found'], 404);
        }

        if ($validated['action'] === 'approve_member') {
            $member->update(['approved_at' => now()]);
            return response()->json(['message' => 'Member approved']);
        }

        $member->update(['approved_at' => null]);
        return response()->json(['message' => 'Member rejected']);
    }

    public function sendExchangeRequest(Request $request)
    {
        $tenant = app('tenant');
        $user = auth()->user();

        $validated = $request->validate([
            'tenant_two' => 'required|exists:tenants,id',
            'message' => 'nullable|string|max:1000',
        ]);

        if ($validated['tenant_two'] === $tenant->id) {
            return response()->json(['message' => 'Cannot send request to yourself'], 400);
        }

        if (GrowthExchangeRequest::where([
            'tenant_one' => $tenant->id,
            'tenant_two' => $validated['tenant_two'],
        ])->orWhere([
            'tenant_one' => $validated['tenant_two'],
            'tenant_two' => $tenant->id,
        ])->whereNotIn('status', ['cancelled', 'declined', 'completed'])->exists()) {
            return response()->json(['message' => 'Exchange request already exists'], 400);
        }

        $request = GrowthExchangeRequest::create([
            'tenant_one' => $tenant->id,
            'tenant_two' => $validated['tenant_two'],
            'status' => 'pending',
            'message' => $validated['message'] ?? '',
            'requested_by' => $user->id,
        ]);

        event(new \App\Events\Growth\ExchangeRequestSent(
            $request,
            $user,
            \App\Models\Tenant::find($validated['tenant_two'])?->users()->first()
        ));

        return response()->json([
            'message' => 'Exchange request sent successfully',
            'request' => $request,
        ], 201);
    }

    public function acceptExchangeRequest(GrowthExchangeRequest $request)
    {
        $user = auth()->user();
        $tenant = app('tenant');

        if ($request->tenant_one !== $tenant->id && $request->tenant_two !== $tenant->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if (!$request->isPending()) {
            return response()->json(['message' => 'Request is no longer pending'], 400);
        }

        $request->accept($user->id);

        event(new \App\Events\Growth\ExchangeRequestAccepted($request, $user));

        return response()->json([
            'message' => 'Exchange request accepted',
            'request' => $request,
        ]);
    }

    public function declineExchangeRequest(GrowthExchangeRequest $request)
    {
        $user = auth()->user();
        $tenant = app('tenant');

        if ($request->tenant_one !== $tenant->id && $request->tenant_two !== $tenant->id) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->decline();

        return response()->json(['message' => 'Exchange request declined']);
    }

    public function completeExchangeRequest(GrowthExchangeRequest $request)
    {
        $user = auth()->user();
        $tenant = app('tenant');

        if (!$request->isAccepted()) {
            return response()->json(['message' => 'Request must be accepted first'], 400);
        }

        $request->complete();

        event(new \App\Events\Growth\ExchangeCompleted(
            $request,
            $tenant,
            \App\Models\Tenant::find($request->tenant_two)->users()->first()
        ));

        return response()->json(['message' => 'Exchange completed']);
    }

    public function exploreExchangeRequest(GrowthExchangeRequest $request)
    {
        return response()->json($request->load(['tenantOne', 'tenantTwo', 'requestedBy']));
    }

    public function exchangeRequests(Request $request)
    {
        $tenant = app('tenant');

        $requests = GrowthExchangeRequest::where(function ($q) use ($tenant) {
            $q->where('tenant_one', $tenant->id)
                ->orWhere('tenant_two', $tenant->id);
        })
            ->with(['tenantOne', 'tenantTwo'])
            ->latest()
            ->paginate($request->input('per_page', 20));

        return response()->json($requests);
    }
}