<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\CommunityMember;
use App\Models\CommunityPost;
use App\Models\SocialPost;
use App\Jobs\Pod\FanOutPodNotifications;
use App\Services\Pod\PodCommunityService;
use Illuminate\Http\Request;

class CommunityController extends Controller
{
    public function index(Request $request)
    {
        $tenant = app('tenant');
        $user = auth()->user();

        $communities = Community::where('tenant_id', $tenant->id)
            ->where('status', Community::STATUS_ACTIVE)
            ->where(function ($q) use ($user) {
                $q->where(function ($public) {
                    $public->where('visibility', Community::VISIBILITY_PUBLIC)
                        ->orWhereNull('visibility');
                })->orWhereHas('members', fn ($m) => $m->where('user_id', $user?->id)
                    ->where('status', CommunityMember::STATUS_APPROVED));
            })
            ->withCount(['members', 'posts'])
            ->when($request->filled('search'), fn ($q) => $q->where(fn ($s) => $s->where('name', 'like', '%'.$request->input('search').'%')->orWhere('description', 'like', '%'.$request->input('search').'%')))
            ->latest()
            ->paginate(20);

        return response()->json($communities);
    }

    public function myPods(Request $request)
    {
        $tenant = app('tenant');
        $user = auth()->user();

        $pods = Community::where('tenant_id', $tenant->id)
            ->where('status', Community::STATUS_ACTIVE)
            ->whereHas('members', fn ($q) => $q->where('user_id', $user->id)->where('status', CommunityMember::STATUS_APPROVED))
            ->withCount(['members', 'posts'])
            ->latest()
            ->paginate($request->input('per_page', 20));

        return response()->json($pods);
    }

    public function store(Request $request)
    {
        $tenant = app('tenant');

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'slug' => 'required|string|unique:communities,slug',
            'description' => 'nullable|string',
            'is_public' => 'boolean',
            'requires_approval' => 'boolean',
        ]);

        $community = Community::create(array_merge($validated, [
            'tenant_id' => $tenant->id,
            'created_by' => auth()->id(),
        ]));

        return response()->json($community, 201);
    }

    public function show(Community $community)
    {
        $policy = new \App\Policies\PodPolicy();
        if (!$policy->view(auth()->user(), $community)) {
            return response()->json(['message' => 'This POD is private or unavailable.'], 403);
        }

        return response()->json($community->load('rules')->loadCount(['members', 'posts']));
    }

    public function join(Community $community)
    {
        $user = auth()->user();
        $policy = new \App\Policies\PodPolicy();

        $existing = $community->members()->where('user_id', $user->id)->first();
        if ($existing && $existing->status !== CommunityMember::STATUS_REJECTED) {
            return response()->json(['message' => 'Already a member.'], 422);
        }
        if (($community->status ?? Community::STATUS_ACTIVE) !== Community::STATUS_ACTIVE) {
            return response()->json(['message' => 'This POD is currently unavailable.'], 422);
        }
        $joinPolicy = $community->join_policy ?? ($community->requires_approval ? 'approval' : 'open');
        if ($joinPolicy === 'invitation') {
            return response()->json(['message' => 'This POD is invite-only.'], 422);
        }
        if (!$policy->join($user, $community)) {
            return response()->json(['message' => 'You cannot join this POD right now.'], 422);
        }

        $needsApproval = $joinPolicy === 'approval' || (bool) $community->requires_approval;
        $member = CommunityMember::updateOrCreate(
            ['community_id' => $community->id, 'user_id' => $user->id],
            [
                'role' => CommunityMember::ROLE_MEMBER,
                'status' => $needsApproval ? CommunityMember::STATUS_PENDING : CommunityMember::STATUS_APPROVED,
                'joined_at' => now(),
                'approved_at' => $needsApproval ? null : now(),
                'invitation_token' => null,
            ]
        );

        return response()->json($member, 201);
    }

    public function leave(Community $community)
    {
        $user = auth()->user();

        CommunityMember::where('community_id', $community->id)
            ->where('user_id', $user->id)
            ->delete();

        return response()->json(['message' => 'Left community successfully']);
    }

    public function members(Community $community)
    {
        $policy = new \App\Policies\PodPolicy();
        if (!$policy->view(auth()->user(), $community)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        $members = $community->members()
            ->where('status', CommunityMember::STATUS_APPROVED)
            ->with('user')
            ->get()
            ->makeHidden(['invitation_token']);

        return response()->json($members);
    }

    public function posts(Request $request, Community $community)
    {
        $policy = new \App\Policies\PodPolicy();
        if (!$policy->view(auth()->user(), $community)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        $posts = $community->posts()->with(['user', 'socialPost.account.platform'])
            ->where('status', CommunityPost::STATUS_APPROVED)
            ->visible()
            ->when($request->filled('platform'), fn ($q) => $q->where('platform', $request->input('platform')))
            ->orderByRaw('COALESCE(published_at, shared_at, created_at) DESC')
            ->paginate($request->input('per_page', 20));

        return response()->json($posts);
    }

    public function feed(Request $request, Community $community)
    {
        $policy = new \App\Policies\PodPolicy();
        if (!$policy->view(auth()->user(), $community)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        $items = $community->posts()->with(['user', 'socialPost.account.platform'])
            ->where('status', CommunityPost::STATUS_APPROVED)
            ->visible()
            ->when($request->filled('platform'), fn ($q) => $q->where('platform', $request->input('platform')))
            ->orderByRaw('COALESCE(published_at, shared_at, created_at) DESC')
            ->paginate($request->input('per_page', 20))
            ->through(fn ($i) => [
                'id' => $i->id,
                'author' => ['id' => $i->user?->id, 'name' => $i->user?->name],
                'pod' => ['id' => $community->id, 'name' => $community->name],
                'platform' => $i->platform,
                'published_at' => $i->published_at ?? $i->created_at,
                'caption' => $i->preview_text ?? $i->content,
                'permalink' => $i->permalink,
                'available' => $i->isAvailable(),
                'feed_status' => $i->feed_status ?? 'visible',
                'social_post_id' => $i->social_post_id,
            ]);

        return response()->json($items);
    }

    public function notifications(Community $community)
    {
        $user = auth()->user();

        $notifications = $community->notifications()
            ->where('user_id', $user->id)
            ->latest()
            ->paginate(20);

        return response()->json($notifications);
    }

    public function allNotifications(Request $request)
    {
        $items = \App\Models\CommunityNotification::forUser(auth()->id())
            ->with('community')
            ->latest()
            ->paginate($request->input('per_page', 20));

        return response()->json($items);
    }

    public function unreadCount()
    {
        return response()->json(['unread' => \App\Models\CommunityNotification::forUser(auth()->id())->unread()->count()]);
    }

    public function markRead(\App\Models\CommunityNotification $notification)
    {
        abort_unless((int) $notification->user_id === (int) auth()->id(), 403);
        $notification->markAsRead();

        return response()->json(['message' => 'Marked as read.']);
    }

    public function sharePost(Community $community, Request $request)
    {
        $user = auth()->user();
        $policy = new \App\Policies\PodPolicy();

        if (!$policy->view($user, $community)) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        if (($community->status ?? Community::STATUS_ACTIVE) !== Community::STATUS_ACTIVE) {
            return response()->json(['message' => 'This POD is currently unavailable.'], 422);
        }
        $isMember = $community->members()
            ->where('user_id', $user->id)
            ->where('status', CommunityMember::STATUS_APPROVED)
            ->exists();
        if (!$isMember) {
            return response()->json(['message' => 'Join this POD before sharing a post.'], 403);
        }

        $validated = $request->validate([
            'social_post_id' => 'required|exists:social_posts,id',
            'content' => 'nullable|string',
        ]);

        // Only the author's own social posts may be shared into a POD.
        $socialPost = SocialPost::where('id', $validated['social_post_id'])
            ->where('user_id', $user->id)
            ->with('account.platform')
            ->first();
        if (!$socialPost) {
            return response()->json(['message' => 'Post not found for this account.'], 404);
        }

        $existing = CommunityPost::where('community_id', $community->id)
            ->where('social_post_id', $socialPost->id)
            ->first();
        if ($existing) {
            return response()->json(['message' => 'Already shared in this POD.', 'item' => $existing], 200);
        }

        $caption = $validated['content'] ?? (is_string($socialPost->content) ? mb_substr($socialPost->content, 0, 500) : null);
        $platform = strtolower($socialPost->account?->platform?->slug ?? $socialPost->platform?->slug ?? '');

        $post = CommunityPost::create([
            'community_id' => $community->id,
            'user_id' => $user->id,
            'social_post_id' => $socialPost->id,
            'social_account_id' => $socialPost->account_id,
            'platform' => $platform ?: null,
            'external_post_id' => PodCommunityService::resolveExternalId($socialPost),
            'permalink' => PodCommunityService::resolvePermalink($socialPost),
            'content' => $caption,
            'preview_text' => $caption,
            'type' => CommunityPost::TYPE_SOCIAL_POST,
            'status' => CommunityPost::STATUS_APPROVED,
            'feed_status' => CommunityPost::FEED_VISIBLE,
            'shared_at' => now(),
            'published_at' => $socialPost->updated_at,
        ]);

        FanOutPodNotifications::dispatch($community->id, $post->id, $user->id);

        return response()->json($post, 201);
    }
}
