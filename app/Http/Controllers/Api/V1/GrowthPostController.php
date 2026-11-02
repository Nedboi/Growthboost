<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthPost;
use App\Models\Growth\GrowthPostComment;
use App\Models\Growth\GrowthPostLike;
use App\Models\Growth\GrowthPostShare;
use App\Policies\Growth\GrowthPolicy;
use Illuminate\Http\Request;

class GrowthPostController extends Controller
{
    protected GrowthPolicy $policy;

    public function __construct(GrowthPolicy $policy)
    {
        $this->policy = $policy;
    }

    public function index(Request $request)
    {
        $tenant = app('tenant');

        $query = GrowthPost::published()
            ->where('tenant_id', $tenant->id);

        if ($request->filled('pod_id')) {
            $query->where('pod_id', $request->input('pod_id'));
        }

        if ($request->filled('type')) {
            $query->where('type', $request->input('type'));
        }

        if ($request->filled('keyword')) {
            $query->where('title', 'like', "%{$request->input('keyword')}%")
                ->orWhere('caption', 'like', "%{$request->input('keyword')}%");
        }

        $posts = $query->with(['pod', 'product', 'tenant'])
            ->latest()
            ->paginate($request->input('per_page', 20));

        return response()->json($posts);
    }

    public function store(Request $request)
    {
        $tenant = app('tenant');
        $user = auth()->user();

        $validated = $request->validate([
            'pod_id' => 'required|exists:growth_pods,id',
            'title' => 'required|string|max:255',
            'caption' => 'nullable|string',
            'media' => 'nullable|array',
            'hashtags' => 'nullable|array',
            'visibility' => 'sometimes|in:public,members_only,private',
            'type' => 'sometimes|in:post,video,review,update,campaign,ai_generated',
            'product_id' => 'nullable|exists:products,id',
        ]);

        $pod = \App\Models\Growth\GrowthPod::find($validated['pod_id']);

        if (!$pod || !$pod->members()->where('user_id', $user->id)->exists()) {
            return response()->json(['message' => 'Unauthorized to post in this pod'], 403);
        }

        $post = GrowthPost::create(array_merge($validated, [
            'tenant_id' => $tenant->id,
            'status' => 'published',
        ]));

        event(new \App\Events\Growth\PostCreated($post, $user));

        return response()->json($post->load(['pod', 'tenant', 'product']), 201);
    }

    public function show(GrowthPost $post)
    {
        $user = auth()->user();

        if (!$this->policy->viewPost($user, $post)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $post->load(['pod', 'tenant', 'product']);

        $post->likes = GrowthPostLike::where('post_id', $post->id)->count();
        $post->comments = GrowthPostComment::where('post_id', $post->id)
            ->where('status', 'approved')
            ->count();
        $post->shares = GrowthPostShare::where('post_id', $post->id)->count();

        return response()->json($post);
    }

    public function update(Request $request, GrowthPost $post)
    {
        $user = auth()->user();

        if (!$this->policy->updatePost($user, $post)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'title' => 'sometimes|string|max:255',
            'caption' => 'sometimes|nullable|string',
            'media' => 'sometimes|nullable|array',
            'hashtags' => 'sometimes|nullable|array',
            'visibility' => 'sometimes|in:public,members_only,private',
            'status' => 'sometimes|in:draft,published,archived',
        ]);

        $post->update($validated);

        return response()->json($post);
    }

    public function destroy(GrowthPost $post)
    {
        $user = auth()->user();

        if (!$this->policy->deletePost($user, $post)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $post->delete();

        return response()->json(['message' => 'Post deleted successfully']);
    }

    public function like(GrowthPost $post)
    {
        $user = auth()->user();

        if ($this->policy->likePost($user, $post)) {
            $alreadyLiked = $post->hasUserLiked($user->id);
            $post->toggleLike($post->id, $user->id);
            if (!$alreadyLiked) {
                $post->increment('likes');
            } else {
                $post->decrement('likes');
            }
        }

        $post->refresh();

        return response()->json([
            'likes' => $post->likes,
            'liked' => $post->hasUserLiked($user->id),
        ]);
    }

    public function unlike(GrowthPost $post)
    {
        $user = auth()->user();

        GrowthPostLike::where('post_id', $post->id)
            ->where('user_id', $user->id)
            ->delete();

        $post->decrement('likes');

        return response()->json(['likes' => $post->likes]);
    }

    public function comments(GrowthPost $post, Request $request)
    {
        $comments = GrowthPostComment::where('post_id', $post->id)
            ->where('status', 'approved')
            ->with('user')
            ->latest()
            ->paginate($request->input('per_page', 20));

        return response()->json($comments);
    }

    public function addComment(Request $request, GrowthPost $post)
    {
        $user = auth()->user();

        if (!$this->policy->commentPost($user, $post)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $validated = $request->validate([
            'content' => 'required|string|max:1000',
        ]);

        $comment = GrowthPostComment::create(array_merge($validated, [
            'post_id' => $post->id,
            'tenant_id' => app('tenant')->id,
            'user_id' => $user->id,
            'status' => 'approved',
        ]));

        event(new \App\Events\Growth\CommentAdded($post, $comment));

        return response()->json($comment->load('user'), 201);
    }

    public function share(GrowthPost $post)
    {
        $user = auth()->user();

        if (!$this->policy->sharePost($user, $post)) {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $share = GrowthPostShare::create([
            'post_id' => $post->id,
            'tenant_id' => app('tenant')->id,
            'user_id' => $user->id,
            'platform' => 'cross_post',
        ]);

        $post->increment('shares');

        event(new \App\Events\Growth\PostShared($post, $user));

        return response()->json([
            'shares' => $post->shares,
            'share_id' => $share->id,
        ]);
    }

    public function save(GrowthPost $post)
    {
        $user = auth()->user();

        return response()->json([
            'message' => 'Post saved to your collection',
            'post_id' => $post->id,
        ]);
    }

    public function report(Request $request, GrowthPost $post)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'reason' => 'required|string|max:255',
            'details' => 'nullable|string|max:1000',
        ]);

        event(new \App\Events\Growth\PostReported($post, $user, $validated));

        return response()->json(['message' => 'Report submitted successfully']);
    }
}