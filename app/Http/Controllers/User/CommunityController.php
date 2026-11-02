<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CommunityController extends Controller
{
    public function index(Request $request)
    {
        $user = auth_user('web');
        $communities = $user->tenant->communities()
            ->where('status', Community::STATUS_ACTIVE)
            ->where(function ($q) use ($user) {
                $q->where(function ($public) {
                    $public->where('visibility', Community::VISIBILITY_PUBLIC)
                        ->orWhereNull('visibility');
                })->orWhereHas('members', fn ($m) => $m->where('user_id', $user->id)
                    ->where('status', CommunityMember::STATUS_APPROVED));
            })
            ->with(['members' => function ($query) use ($user) {
                $query->where('user_id', $user->id);
            }])
            ->withCount(['members', 'posts'])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$request->input('search').'%')->orWhere('description', 'like', '%'.$request->input('search').'%')))
            ->latest()
            ->paginate(12)
            ->appends($request->all());

        return view('user.communities.index', [
            'communities' => $communities,
            'meta_data'   => ['title' => translate('PODs')],
        ]);
    }

    public function myPods(Request $request)
    {
        $user = auth_user('web');
        $communities = $user->tenant->communities()
            ->where('status', Community::STATUS_ACTIVE)
            ->whereHas('members', fn ($q) => $q->where('user_id', $user->id)->where('status', CommunityMember::STATUS_APPROVED))
            ->withCount(['members', 'posts'])
            ->latest()
            ->paginate(12)
            ->appends($request->all());

        return view('user.communities.index', [
            'communities' => $communities,
            'meta_data'   => ['title' => translate('My PODs')],
        ]);
    }

    public function notifications(Request $request)
    {
        $user = auth_user('web');
        $items = \App\Models\CommunityNotification::forUser($user->id)
            ->with('community')
            ->latest()
            ->paginate(20)
            ->appends($request->all());

        return view('user.communities.notifications', [
            'notifications' => $items,
            'unread' => \App\Models\CommunityNotification::forUser($user->id)->unread()->count(),
            'meta_data' => ['title' => translate('POD Notifications')],
        ]);
    }

    public function markNotificationRead(\App\Models\CommunityNotification $notification)
    {
        abort_unless((int) $notification->user_id === (int) auth_user('web')->id, 403);
        $notification->markAsRead();

        return back()->with('success', translate('Marked as read.'));
    }

    public function create()
    {
        return view('user.communities.create', [
            'meta_data' => ['title' => translate('Create Community')],
        ]);
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:255',
            'description' => 'required|string|max:1000',
            'is_public' => 'nullable|in:0,1',
            'requires_approval' => 'nullable|in:0,1',
            'rules' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $tenant = auth_user('web')->tenant;

        $community = $tenant->communities()->create([
            'name' => $request->name,
            'slug' => $this->uniqueSlug($request->slug ?: Str::slug($request->name)),
            'description' => $request->description,
            'is_public' => $request->is_public ?? 1,
            'requires_approval' => $request->requires_approval ?? 1,
            'visibility' => ($request->is_public ?? 1) ? Community::VISIBILITY_PUBLIC : Community::VISIBILITY_PRIVATE,
            'join_policy' => ($request->requires_approval ?? 1) ? Community::JOIN_APPROVAL : Community::JOIN_OPEN,
        ]);

        if ($request->rules) {
            $rules = explode("\n", $request->rules);
            foreach ($rules as $rule) {
                $trimmedRule = trim($rule);
                if (!empty($trimmedRule)) {
                    $community->rules()->create([
                        'content' => $trimmedRule,
                    ]);
                }
            }
        }

        $community->members()->create([
            'user_id' => auth_user('web')->id,
            'role' => 'moderator',
            'status' => 'approved',
        ]);

        return redirect()->route('user.communities.show', $community->slug)
            ->with('success', 'Community created successfully.');
    }

    public function show(Request $request, Community $community)
    {
        $user = auth_user('web');
        $policy = new \App\Policies\PodPolicy();
        if (!$policy->view($user, $community)) {
            abort(403, 'This POD is private or unavailable.');
        }

        $membership = $community->members()->where('user_id', $user->id)->first();
        $isMember = $membership && $membership->status === CommunityMember::STATUS_APPROVED;
        $hasRequested = (bool) $membership && $membership->status === CommunityMember::STATUS_PENDING;

        $posts = $community->posts()
            ->with(['user', 'socialPost.account.platform'])
            ->where('status', CommunityPost::STATUS_APPROVED)
            ->visible()
            ->when($request->filled('platform'), fn ($q) => $q->where('platform', $request->input('platform')))
            ->orderByRaw('COALESCE(published_at, shared_at, created_at) DESC')
            ->paginate(10)
            ->appends($request->all());

        return view('user.communities.show', [
            'community'   => $community,
            'posts'       => $posts,
            'isMember'    => $isMember,
            'membership'  => $membership,
            'hasRequested'=> $hasRequested,
            'meta_data'   => ['title' => $community->name],
        ]);
    }

    public function acceptInvite(Request $request, Community $community)
    {
        $user = auth_user('web');
        $token = (string) $request->input('token');
        $member = $community->members()->where('user_id', $user->id)->first();
        if (!$member || $member->status === CommunityMember::STATUS_APPROVED || empty($member->invitation_token) || !hash_equals($member->invitation_token, $token)) {
            return back()->with('error', 'This invitation is invalid or unavailable.');
        }
        $member->update(['status' => CommunityMember::STATUS_APPROVED, 'approved_at' => now(), 'joined_at' => now(), 'invitation_token' => null]);

        return back()->with('success', 'Invitation accepted. Welcome to the POD.');
    }

    public function join(Community $community)
    {
        $user = auth_user('web');
        $policy = new \App\Policies\PodPolicy();

        $existingMember = $community->members()
            ->where('user_id', $user->id)
            ->first();

        if ($existingMember && $existingMember->status === CommunityMember::STATUS_REJECTED) {
            // A rejected request may be sent again when the POD allows joins.
            $existingMember = null;
        }

        if ($existingMember) {
            return back()->with('error', 'You already have a membership record for this POD.');
        }

        if (($community->status ?? 'active') !== 'active') {
            return back()->with('error', 'This POD is currently unavailable.');
        }

        $joinPolicy = $community->join_policy ?? ($community->requires_approval ? 'approval' : 'open');
        if ($joinPolicy === 'invitation') {
            return back()->with('error', 'This POD is invite-only. Ask a moderator for an invitation.');
        }

        if (!$policy->join($user, $community)) {
            return back()->with('error', 'You cannot join this POD right now (it may be full or private).');
        }

        $needsApproval = $joinPolicy === 'approval' || (bool) $community->requires_approval;
        $community->members()->updateOrCreate(
            ['user_id' => $user->id],
            [
                'role' => CommunityMember::ROLE_MEMBER,
                'status' => $needsApproval ? CommunityMember::STATUS_PENDING : CommunityMember::STATUS_APPROVED,
                'joined_at' => now(),
                'approved_at' => $needsApproval ? null : now(),
                'invitation_token' => null,
            ]
        );

        return back()->with('success', $needsApproval ? 'Join request submitted. Waiting for approval.' : 'You have joined the POD successfully.');
    }

    public function leave(Community $community)
    {
        $member = $community->members()
            ->where('user_id', auth_user('web')->id)
            ->first();

        if (!$member) {
            return back()->with('error', 'You are not a member of this community.');
        }

        $member->delete();

        return back()->with('success', 'You have left the community.');
    }

    public function destroy(Community $community)
    {
        $user = auth_user('web');
        $policy = new \App\Policies\PodPolicy();
        abort_unless($policy->moderate($user, $community), 403, 'Only POD moderators can delete this POD.');

        $community->posts()->delete();
        $community->rules()->delete();
        $community->members()->delete();
        $community->delete();

        return redirect()->route('user.communities.index')
            ->with('success', 'Community deleted successfully.');
    }

    protected function uniqueSlug(string $slug): string
    {
        $slug = $slug !== '' ? $slug : 'pod';
        $base = $slug;
        $i = 1;
        while (Community::where('slug', $slug)->exists()) {
            $slug = $base.'-'.$i++;
        }
        return $slug;
    }
}