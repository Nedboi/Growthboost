<?php

namespace App\Http\Controllers\User\Mobile;

use App\Http\Controllers\Controller;
use App\Models\Community;
use App\Models\CommunityBlock;
use App\Models\CommunityBookmark;
use App\Models\CommunityComment;
use App\Models\CommunityFollow;
use App\Models\CommunityMember;
use App\Models\CommunityNotification;
use App\Models\CommunityPost;
use App\Models\CommunityPostLike;
use App\Models\CommunityReport;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Screen 9 — POD Community (mobile, first-class module).
 *
 * Feed, composer, comments, likes/saves, follows, groups, member profiles,
 * notifications, reports and blocks — all persisted in the community_*
 * tables. Visibility is enforced server-side: private group content is
 * never returned to non-members, and block relationships filter the feed
 * in both directions.
 */
class PodController extends Controller
{
    protected int $userId;
    protected int $tenantId;

    public function __construct()
    {
        $this->middleware(function ($request, $next) {
            $user = auth_user('web');
            $this->userId   = (int) $user->id;
            $this->tenantId = (int) $user->tenant_id;

            return $next($request);
        });
    }

    /* ------------------------------------------------------------------ *
     * Feed
     * ------------------------------------------------------------------ */

    public function index(Request $request): View
    {
        $tab     = (string) $request->input('tab', 'for_you');
        $search  = trim((string) $request->input('q', ''));
        $tabs    = ['for_you', 'following', 'trending', 'groups'];

        $myGroupIds = $this->myApprovedGroupIds();
        $blockedIds = $this->blockedUserIds();

        $query = CommunityPost::query()
            ->with(['user.file', 'community', 'product'])
            ->where('status', CommunityPost::STATUS_APPROVED)
            ->visible()
            ->whereIn('community_id', $this->visibleGroupIds());

        if ($blockedIds->isNotEmpty()) {
            $query->whereNotIn('user_id', $blockedIds);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('content', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%");
            });
        }

        match ($tab) {
            'following' => $query
                ->whereIn('user_id', $this->followingIds())
                ->latest(),
            'trending'  => $query
                ->where('created_at', '>=', now()->subDays(14))
                ->orderByRaw('(likes_count + comments_count * 2 + saves_count) DESC')
                ->orderByDesc('created_at'),
            'groups'    => $query
                ->whereIn('community_id', $myGroupIds)
                ->latest(),
            default     => $query
                ->orderByRaw('CASE WHEN community_id IN ('.($myGroupIds->implode(',') ?: '-1').') THEN 0 ELSE 1 END')
                ->orderByDesc('created_at'),
        };

        $posts = $query->paginate(10)->appends($request->query());

        $likedIds    = CommunityPostLike::where('user_id', $this->userId)
            ->whereIn('community_post_id', $posts->pluck('id'))->pluck('community_post_id');
        $savedIds    = CommunityBookmark::where('user_id', $this->userId)
            ->whereIn('community_post_id', $posts->pluck('id'))->pluck('community_post_id');
        $authorIds   = $posts->pluck('user_id')->unique();
        $followedIds = CommunityFollow::where('follower_id', $this->userId)
            ->whereIn('following_id', $authorIds)->pluck('following_id');

        return view('user.app.pod.index', [
            'meta_data' => ['title' => translate('POD Community')],
            'posts'     => $posts,
            'tab'       => in_array($tab, $tabs, true) ? $tab : 'for_you',
            'tabs'      => $tabs,
            'search'    => $search,
            'likedIds'  => $likedIds,
            'savedIds'  => $savedIds,
            'followedIds' => $followedIds,
            'myGroupIds'  => $myGroupIds,
            'unreadCount' => CommunityNotification::forUser($this->userId)->unread()->count(),
        ]);
    }

    /* ------------------------------------------------------------------ *
     * Post detail + comments
     * ------------------------------------------------------------------ */

    public function post(Request $request, int $postId): View
    {
        $post = $this->visiblePost($postId);

        $comments = CommunityComment::with(['user.file', 'replies.user.file'])
            ->where('community_post_id', $post->id)
            ->visible()
            ->whereNull('parent_id')
            ->latest()
            ->paginate(15)
            ->appends($request->query());

        return view('user.app.pod.post', [
            'meta_data'   => ['title' => translate('Post')],
            'post'        => $post,
            'comments'    => $comments,
            'liked'       => CommunityPostLike::where('user_id', $this->userId)
                ->where('community_post_id', $post->id)->exists(),
            'saved'       => CommunityBookmark::where('user_id', $this->userId)
                ->where('community_post_id', $post->id)->exists(),
            'canModerate' => $this->canModerate($post),
        ]);
    }

    public function comments(Request $request, int $postId)
    {
        $post = $this->visiblePost($postId);

        $comments = CommunityComment::with(['user.file', 'replies.user.file'])
            ->where('community_post_id', $post->id)
            ->visible()
            ->whereNull('parent_id')
            ->latest()
            ->paginate(15)
            ->appends($request->query());

        $html = '';
        foreach ($comments as $comment) {
            $html .= view('user.app.pod._comment', ['comment' => $comment])->render();
        }

        return response()->json([
            'status' => true,
            'html'   => $html,
            'count'  => (int) $post->comments()->visible()->count(),
            'next'   => $comments->nextPageUrl(),
        ]);
    }

    public function storeComment(Request $request, int $postId)
    {
        $post = $this->visiblePost($postId);

        $request->validate([
            'content'   => 'required|string|max:2000',
            'parent_id' => 'nullable|integer|exists:community_comments,id',
        ]);

        // Membership rule: approved members only can comment.
        if (!$this->isApprovedMember((int) $post->community_id)) {
            return response()->json(['status' => false, 'message' => translate('Join this group to comment.')], 403);
        }

        $parentId = $request->input('parent_id');
        if ($parentId) {
            $parent = CommunityComment::find($parentId);
            if (!$parent || (int) $parent->community_post_id !== $post->id) {
                return response()->json(['status' => false, 'message' => translate('Invalid comment thread.')], 422);
            }
        }

        $comment = DB::transaction(function () use ($request, $post, $parentId) {
            $comment = CommunityComment::create([
                'community_post_id' => $post->id,
                'user_id'           => $this->userId,
                'parent_id'         => $parentId,
                'content'           => $request->input('content'),
                'status'            => CommunityComment::STATUS_VISIBLE,
            ]);

            CommunityPost::whereKey($post->id)->increment('comments_count');

            if ((int) $post->user_id !== $this->userId) {
                CommunityNotification::create([
                    'community_id' => $post->community_id,
                    'user_id'      => (int) $post->user_id,
                    'actor_id'     => $this->userId,
                    'type'         => CommunityNotification::TYPE_COMMENT,
                    'title'        => translate('New comment on your post'),
                    'message'      => Str::limit($request->input('content'), 120),
                    'data'         => ['post_id' => $post->id],
                ]);
            }

            return $comment;
        });

        return response()->json([
            'status'  => true,
            'html'    => view('user.app.pod._comment', ['comment' => $comment->load('user.file')])->render(),
            'count'   => (int) $post->fresh()->comments_count,
            'message' => translate('Comment posted.'),
        ]);
    }

    public function updateComment(Request $request, int $commentId)
    {
        $comment = CommunityComment::find($commentId);
        abort_unless($comment && $comment->status !== CommunityComment::STATUS_DELETED, 404);

        $post = $comment->post;
        $canEdit = (int) $comment->user_id === $this->userId
            || ($post && $this->canModerate($post));
        if (!$canEdit) {
            return response()->json(['status' => false, 'message' => translate('Not authorized.')], 403);
        }

        $request->validate(['content' => 'required|string|max:2000']);

        $comment->update([
            'content'   => $request->input('content'),
            'edited_at' => now(),
        ]);

        return response()->json(['status' => true, 'message' => translate('Comment updated.')]);
    }

    public function destroyComment(int $commentId)
    {
        $comment = CommunityComment::find($commentId);
        abort_unless($comment && $comment->status !== CommunityComment::STATUS_DELETED, 404);

        $post = $comment->post;
        $canDelete = (int) $comment->user_id === $this->userId
            || ($post && (int) $post->user_id === $this->userId)
            || ($post && $this->canModerate($post));

        if (!$canDelete) {
            return response()->json(['status' => false, 'message' => translate('Not authorized.')], 403);
        }

        DB::transaction(function () use ($comment) {
            $comment->update(['status' => CommunityComment::STATUS_DELETED]);
            CommunityPost::whereKey($comment->community_post_id)->decrement('comments_count');
        });

        return response()->json(['status' => true, 'message' => translate('Comment deleted.')]);
    }

    /* ------------------------------------------------------------------ *
     * Likes / saves / follows (idempotent toggles)
     * ------------------------------------------------------------------ */

    public function like(int $postId)
    {
        $post = $this->visiblePost($postId);

        $active = DB::transaction(function () use ($post) {
            $existing = CommunityPostLike::where('community_post_id', $post->id)
                ->where('user_id', $this->userId)
                ->first();

            if ($existing) {
                $existing->delete();
                CommunityPost::whereKey($post->id)->where('likes_count', '>', 0)->decrement('likes_count');
                $active = false;
            } else {
                CommunityPostLike::create(['community_post_id' => $post->id, 'user_id' => $this->userId]);
                CommunityPost::whereKey($post->id)->increment('likes_count');
                $active = true;
            }

            if ($active && (int) $post->user_id !== $this->userId) {
                CommunityNotification::firstOrCreate([
                    'community_id' => $post->community_id,
                    'user_id'      => (int) $post->user_id,
                    'actor_id'     => $this->userId,
                    'type'         => 'like',
                    'feed_item_id' => null,
                ], [
                    'title' => translate('New like on your post'),
                    'message' => translate('Someone liked your post.'),
                    'data'  => ['post_id' => $post->id],
                ]);
            }

            return $active;
        });

        return response()->json([
            'status'  => true,
            'active'  => $active,
            'count'   => (int) $post->fresh()->likes_count,
            'message' => $active ? translate('Liked.') : translate('Like removed.'),
        ]);
    }

    public function save(int $postId)
    {
        $post = $this->visiblePost($postId);

        $existing = CommunityBookmark::where('community_post_id', $post->id)
            ->where('user_id', $this->userId)
            ->first();

        if ($existing) {
            $existing->delete();
            CommunityPost::whereKey($post->id)->where('saves_count', '>', 0)->decrement('saves_count');
            $active = false;
        } else {
            CommunityBookmark::create(['community_post_id' => $post->id, 'user_id' => $this->userId]);
            CommunityPost::whereKey($post->id)->increment('saves_count');
            $active = true;
        }

        return response()->json([
            'status'  => true,
            'active'  => $active,
            'count'   => (int) $post->fresh()->saves_count,
            'message' => $active ? translate('Saved.') : translate('Removed from saved.'),
        ]);
    }

    public function follow(int $userId)
    {
        abort_if($userId === $this->userId, 422, 'You cannot follow yourself.');

        $target = \App\Models\User::find($userId);
        abort_unless($target && (int) $target->tenant_id === $this->tenantId, 404);

        $existing = CommunityFollow::where('follower_id', $this->userId)
            ->where('following_id', $userId)
            ->first();

        if ($existing) {
            $existing->delete();
            $active = false;
        } else {
            CommunityFollow::firstOrCreate([
                'follower_id'  => $this->userId,
                'following_id' => $userId,
            ], ['tenant_id' => $this->tenantId]);
            $active = true;
        }

        return response()->json([
            'status'  => true,
            'active'  => $active,
            'count'   => (int) CommunityFollow::where('following_id', $userId)->count(),
            'message' => $active ? translate('Following.') : translate('Unfollowed.'),
        ]);
    }

    /* ------------------------------------------------------------------ *
     * Composer (create / edit / delete posts)
     * ------------------------------------------------------------------ */

    public function compose(Request $request)
    {
        $user = auth_user('web');

        return view('user.app.pod.compose', [
            'meta_data'  => ['title' => translate('New Post')],
            'groups'     => Community::where('tenant_id', $this->tenantId)
                ->where('status', Community::STATUS_ACTIVE)
                ->whereHas('members', fn ($q) => $q->where('user_id', $this->userId)
                    ->where('status', CommunityMember::STATUS_APPROVED))
                ->get(['id', 'name', 'slug']),
            'categories' => CommunityPost::CATEGORIES,
            'products'   => Product::forTenant((int) $user->tenant_id)->active()->latest()->take(30)
                ->get(['id', 'name', 'price', 'currency']),
        ]);
    }

    public function storePost(Request $request)
    {
        $request->validate([
            'community_id' => 'required|integer|exists:communities,id',
            'content'      => 'required_without:media.*|nullable|string|max:5000',
            'title'        => 'nullable|string|max:255',
            'category'     => 'required|in:'.implode(',', \App\Models\CommunityPost::CATEGORIES),
            'product_id'   => 'nullable|integer|exists:products,id',
            'media'        => 'nullable|array|max:4',
            'media.*'      => 'file|mimes:jpg,jpeg,png,gif,webp,mp4,webm|max:8192',
        ]);

        $community = Community::find($request->input('community_id'));
        abort_unless($community && (int) $community->tenant_id === $this->tenantId, 403);

        if (!$request->filled('content') && !$request->hasFile('media')) {
            return back()->withErrors(['content' => translate('Write something or attach at least one image.')])
                ->withInput();
        }

        if (!$this->isApprovedMember($community->id)) {
            return back()->with(response_status('Join this group before posting.', 'error'));
        }

        if ($request->filled('product_id')) {
            $ownsProduct = Product::forTenant((int) auth_user('web')->tenant_id)
                ->where('id', $request->input('product_id'))->exists();
            if (!$ownsProduct) {
                return back()->with(response_status('That product is not available in your store.', 'error'));
            }
        }

        $media = $this->storeMedia($request);
        if (is_string($media)) {
            return back()->with(response_status($media, 'error'));
        }

        $post = CommunityPost::create([
            'community_id' => $community->id,
            'user_id'      => $this->userId,
            'title'        => $request->input('title'),
            'content'      => $request->input('content'),
            'category'     => $request->input('category'),
            'product_id'   => $request->input('product_id'),
            'media'        => $media ?: null,
            'type'         => 'discussion',
            'status'       => CommunityPost::STATUS_APPROVED,
            'feed_status'  => CommunityPost::FEED_VISIBLE,
        ]);

        return redirect()->route('user.pod.post', $post->id)
            ->with(response_status('Your post is live in '.$community->name.'.'));
    }

    public function editPost(int $postId): View
    {
        $post = $this->ownedPost($postId);

        return view('user.app.pod.compose', [
            'meta_data'  => ['title' => translate('Edit Post')],
            'post'       => $post,
            'groups'     => Community::where('tenant_id', $this->tenantId)
                ->where('id', $post->community_id)->get(['id', 'name', 'slug']),
            'categories' => \App\Models\CommunityPost::CATEGORIES,
            'products'   => collect(),
        ]);
    }

    public function updatePost(Request $request, int $postId)
    {
        $post = $this->ownedPost($postId);

        $request->validate([
            'content'    => 'nullable|string|max:5000',
            'title'      => 'nullable|string|max:255',
            'category'   => 'required|in:'.implode(',', CommunityPost::CATEGORIES),
            'product_id' => 'nullable|integer|exists:products,id',
        ]);

        if (!$request->filled('content') && !is_array($post->media) && !$post->product_id) {
            return back()->withErrors(['content' => translate('A post needs text, media or a product.')])->withInput();
        }

        $post->update([
            'title'      => $request->input('title'),
            'content'    => $request->input('content'),
            'category'   => $request->input('category'),
            'product_id' => $request->input('product_id'),
            'edited_at'  => now(),
        ]);

        return redirect()->route('user.pod.post', $post->id)
            ->with(response_status('Post updated.'));
    }

    public function destroyPost(int $postId)
    {
        $post = $this->ownedPost($postId);

        $post->delete();

        return redirect()->route('user.pod.index')
            ->with(response_status('Post deleted.'));
    }

    /** Moderator-only hide/show of a post in the feed. */
    public function hide(int $postId)
    {
        $post = $this->visiblePost($postId, includeHidden: true);

        if (!$this->canModerate($post)) {
            return response()->json(['status' => false, 'message' => translate('Only moderators can do that.')], 403);
        }

        $hidden = $post->feed_status === CommunityPost::FEED_HIDDEN;
        $post->update([
            'feed_status' => $hidden ? CommunityPost::FEED_VISIBLE : CommunityPost::FEED_HIDDEN,
        ]);

        return response()->json([
            'status'  => true,
            'active'  => !$hidden,
            'message' => $hidden ? translate('Post restored.') : translate('Post hidden from the feed.'),
        ]);
    }

    /* ------------------------------------------------------------------ *
     * Member profiles
     * ------------------------------------------------------------------ */

    public function profile(Request $request, int $userId): View
    {
        $target = \App\Models\User::with(['file', 'communityProfile'])
            ->where('tenant_id', $this->tenantId)
            ->find($userId);
        abort_unless($target, 404);

        $blockedIds = $this->blockedUserIds();
        abort_if($blockedIds->contains($userId), 403, 'Unavailable.');

        $visibleGroups = $this->visibleGroupIds();

        $posts = CommunityPost::with(['community', 'product'])
            ->where('user_id', $userId)
            ->where('status', CommunityPost::STATUS_APPROVED)
            ->visible()
            ->whereIn('community_id', $visibleGroups)
            ->latest()
            ->paginate(10)
            ->appends($request->query());

        return view('user.app.pod.profile', [
            'meta_data'   => ['title' => $target->name],
            'target'      => $target,
            'posts'       => $posts,
            'isSelf'      => $userId === $this->userId,
            'following'   => CommunityFollow::where('follower_id', $this->userId)
                ->where('following_id', $userId)->exists(),
            'followerCount' => CommunityFollow::where('following_id', $userId)->count(),
            'followingCount'=> CommunityFollow::where('follower_id', $userId)->count(),
            'isBlocked'   => CommunityBlock::where('blocker_id', $this->userId)
                ->where('blocked_id', $userId)->exists(),
        ]);
    }

    public function editProfile(): View
    {
        $user = auth_user('web')->load('communityProfile');

        return view('user.app.pod.profile_edit', [
            'meta_data' => ['title' => translate('Edit Profile')],
            'user'      => $user,
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $request->validate([
            'headline' => 'nullable|string|max:150',
            'bio'      => 'nullable|string|max:1000',
            'location' => 'nullable|string|max:120',
            'website'  => 'nullable|url|max:255',
            'niches'   => 'nullable|string|max:300',
        ]);

        $niches = array_values(array_filter(array_map('trim', explode(',', (string) $request->input('niches')))));

        \App\Models\CommunityMemberProfile::updateOrCreate(
            ['user_id' => $this->userId],
            [
                'tenant_id' => $this->tenantId,
                'headline'  => $request->input('headline'),
                'bio'       => $request->input('bio'),
                'location'  => $request->input('location'),
                'website'   => $request->input('website'),
                'niches'    => $niches,
            ]
        );

        return redirect()->route('user.pod.member', $this->userId)
            ->with(response_status('Profile updated.'));
    }

    /* ------------------------------------------------------------------ *
     * Groups
     * ------------------------------------------------------------------ */

    public function groups(Request $request): View
    {
        $search = trim((string) $request->input('q', ''));

        $visibleQuery = Community::where('tenant_id', $this->tenantId)
            ->where('status', Community::STATUS_ACTIVE)
            ->where(function ($q) {
                $q->where('visibility', Community::VISIBILITY_PUBLIC)
                    ->orWhereNull('visibility')
                    ->orWhereHas('members', fn ($m) => $m->where('user_id', $this->userId)
                        ->where('status', CommunityMember::STATUS_APPROVED));
            })
            ->withCount(['members', 'posts']);

        if ($search !== '') {
            $visibleQuery->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%");
            });
        }

        $myGroupIds = $this->myApprovedGroupIds();

        $mine = Community::where('tenant_id', $this->tenantId)
            ->whereHas('members', fn ($q) => $q->where('user_id', $this->userId)
                ->where('status', CommunityMember::STATUS_APPROVED))
            ->withCount(['members', 'posts'])
            ->latest()
            ->get();

        $recommended = $visibleQuery->latest()->take(20)->get()
            ->reject(fn ($c) => $myGroupIds->contains($c->id))
            ->values();

        return view('user.app.pod.groups', [
            'meta_data'   => ['title' => translate('Groups')],
            'mine'        => $mine,
            'recommended' => $recommended,
            'search'      => $search,
            'unreadCount' => CommunityNotification::forUser($this->userId)->unread()->count(),
        ]);
    }

    public function group(Request $request, Community $community): View
    {
        $policy = new \App\Policies\PodPolicy();
        abort_unless($policy->view(auth_user('web'), $community), 403, 'This group is private.');

        $membership = $community->members()->where('user_id', $this->userId)->first();
        $isMember   = $membership && $membership->status === CommunityMember::STATUS_APPROVED;

        $posts = $community->posts()
            ->with(['user.file', 'product'])
            ->where('status', CommunityPost::STATUS_APPROVED)
            ->visible()
            ->orderByRaw('COALESCE(published_at, shared_at, created_at) DESC')
            ->paginate(10)
            ->appends($request->query());

        $showMembers = $isMember
            || ($community->visibility ?? Community::VISIBILITY_PUBLIC) === Community::VISIBILITY_PUBLIC;

        return view('user.app.pod.group', [
            'meta_data'   => ['title' => $community->name],
            'community'   => $community,
            'posts'       => $posts,
            'membership'  => $membership,
            'isMember'    => $isMember,
            'showMembers' => $showMembers,
            'members'     => $showMembers
                ? $community->members()->where('status', CommunityMember::STATUS_APPROVED)
                    ->with('user.file')->latest()->take(30)->get()
                : collect(),
            'canModerate' => $this->canModerateCommunity($community),
        ]);
    }

    /* ------------------------------------------------------------------ *
     * Reports / blocks (safety)
     * ------------------------------------------------------------------ */

    public function report(Request $request)
    {
        $request->validate([
            'type'    => 'required|in:post,comment,user',
            'id'      => 'required|integer',
            'reason'  => 'required|in:spam,harassment,violence,fraud,other',
            'details' => 'nullable|string|max:1000',
        ]);

        $type = $request->input('type');
        $id   = (int) $request->input('id');

        [$modelClass, $model] = match ($type) {
            'post'    => [CommunityPost::class, CommunityPost::find($id)],
            'comment' => [CommunityComment::class, CommunityComment::find($id)],
            'user'    => [\App\Models\User::class, \App\Models\User::where('tenant_id', $this->tenantId)->find($id)],
        };

        if (!$model) {
            return response()->json(['status' => false, 'message' => translate('Content not found.')], 404);
        }

        CommunityReport::firstOrCreate([
            'reporter_id'     => $this->userId,
            'reportable_type' => $modelClass,
            'reportable_id'   => $model->id,
        ], [
            'tenant_id' => $this->tenantId,
            'reason'    => $request->input('reason'),
            'details'   => $request->input('details'),
            'status'    => CommunityReport::STATUS_PENDING,
        ]);

        return response()->json([
            'status'  => true,
            'message' => translate('Report submitted. Our moderators will review it.'),
        ]);
    }

    public function block(Request $request)
    {
        $request->validate(['user_id' => 'required|integer|exists:users,id']);
        $targetId = (int) $request->input('user_id');
        abort_if($targetId === $this->userId, 422, 'You cannot block yourself.');

        $existing = CommunityBlock::where('blocker_id', $this->userId)
            ->where('blocked_id', $targetId)
            ->first();

        if ($existing) {
            $existing->delete();
            $active = false;
        } else {
            CommunityBlock::firstOrCreate([
                'blocker_id' => $this->userId,
                'blocked_id' => $targetId,
            ], ['tenant_id' => $this->tenantId]);
            $active = true;
        }

        return response()->json([
            'status'  => true,
            'active'  => $active,
            'message' => $active ? translate('Member blocked.') : translate('Member unblocked.'),
        ]);
    }

    /* ------------------------------------------------------------------ *
     * Community notifications
     * ------------------------------------------------------------------ */

    public function notifications(Request $request): View
    {
        $items = CommunityNotification::forUser($this->userId)
            ->with('community')
            ->latest()
            ->paginate(20)
            ->appends($request->query());

        return view('user.app.pod.notifications', [
            'meta_data'    => ['title' => translate('Community Notifications')],
            'notifications'=> $items,
            'unreadCount'  => CommunityNotification::forUser($this->userId)->unread()->count(),
        ]);
    }

    public function readNotification(Request $request)
    {
        $id = (int) $request->input('id');
        $notification = CommunityNotification::forUser($this->userId)->find($id);
        abort_unless($notification, 404);

        $notification->markAsRead();

        return response()->json(['status' => true]);
    }

    /* ------------------------------------------------------------------ *
     * Helpers — visibility, membership, moderation
     * ------------------------------------------------------------------ */

    /** Group ids the current user may see: public groups + own memberships. */
    protected function visibleGroupIds()
    {
        return Community::where('tenant_id', $this->tenantId)
            ->where('status', Community::STATUS_ACTIVE)
            ->where(function ($q) {
                $q->where('visibility', Community::VISIBILITY_PUBLIC)
                    ->orWhereNull('visibility')
                    ->orWhereHas('members', fn ($m) => $m->where('user_id', $this->userId)
                        ->where('status', CommunityMember::STATUS_APPROVED));
            })
            ->pluck('id');
    }

    protected function myApprovedGroupIds()
    {
        return Community::where('tenant_id', $this->tenantId)
            ->whereHas('members', fn ($q) => $q->where('user_id', $this->userId)
                ->where('status', CommunityMember::STATUS_APPROVED))
            ->pluck('id');
    }

    /** Block relationships in both directions. */
    protected function blockedUserIds()
    {
        $outgoing = CommunityBlock::where('blocker_id', $this->userId)->pluck('blocked_id');
        $incoming = CommunityBlock::where('blocked_id', $this->userId)->pluck('blocker_id');

        return $outgoing->merge($incoming)->unique()->values();
    }

    protected function followingIds()
    {
        return CommunityFollow::where('follower_id', $this->userId)->pluck('following_id');
    }

    protected function isApprovedMember(int $communityId): bool
    {
        return CommunityMember::where('community_id', $communityId)
            ->where('user_id', $this->userId)
            ->where('status', CommunityMember::STATUS_APPROVED)
            ->exists();
    }

    /** Moderator = group moderator/admin, or the group creator. */
    protected function canModerate(CommunityPost $post): bool
    {
        if ((int) $post->user_id === $this->userId) {
            return true;
        }

        return $this->canModerateCommunity($post->community);
    }

    protected function canModerateCommunity(?Community $community): bool
    {
        if (!$community) {
            return false;
        }
        if ((int) $community->created_by === $this->userId) {
            return true;
        }

        $member = CommunityMember::where('community_id', $community->id)
            ->where('user_id', $this->userId)
            ->first();

        return $member
            && $member->status === CommunityMember::STATUS_APPROVED
            && in_array($member->role, [CommunityMember::ROLE_MODERATOR, CommunityMember::ROLE_ADMIN], true);
    }

    /** Fetch a post only when the current user is allowed to see it. */
    protected function visiblePost(int $postId, bool $includeHidden = false): CommunityPost
    {
        $post = CommunityPost::with(['user.file', 'community', 'product'])
            ->where('id', $postId)
            ->where('status', CommunityPost::STATUS_APPROVED)
            ->when(!$includeHidden, fn ($q) => $q->visible())
            ->first();
        abort_unless($post, 404);

        abort_unless($this->visibleGroupIds()->contains((int) $post->community_id), 403);
        abort_if($this->blockedUserIds()->contains((int) $post->user_id), 403);

        return $post;
    }

    /** Own post only (edit/delete guard). */
    protected function ownedPost(int $postId): CommunityPost
    {
        $post = CommunityPost::find($postId);
        abort_unless($post && (int) $post->user_id === $this->userId, 403);

        return $post;
    }

    /**
     * Store uploaded post media on the public disk.
     * Returns an array of URLs, or an error message string.
     */
    protected function storeMedia(Request $request): array|string
    {
        if (!$request->hasFile('media')) {
            return [];
        }

        $urls = [];
        foreach ($request->file('media') as $file) {
            if (!$file->isValid()) {
                return translate('One of the uploads failed. Please try again.');
            }
            $urls[] = '/storage/'.$file->store('pod/community', 'public');
        }

        return $urls;
    }
}
