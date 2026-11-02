<?php

namespace App\Repositories;

use App\Models\Growth\GrowthPost;
use App\Models\Growth\GrowthPostComment;
use App\Models\Growth\GrowthPostLike;
use App\Models\Growth\GrowthPostShare;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class GrowthPostRepository
{
    public function create(array $data): GrowthPost
    {
        return GrowthPost::create($data);
    }

    public function findById(int $id): ?GrowthPost
    {
        return GrowthPost::with(['pod', 'tenant', 'product', 'likes', 'comments', 'shares'])->find($id);
    }

    public function update(GrowthPost $post, array $data): bool
    {
        return $post->update($data);
    }

    public function delete(GrowthPost $post): bool
    {
        return $post->delete();
    }

    public function getPostsForPod(int $podId, int $perPage = 20): LengthAwarePaginator
    {
        return GrowthPost::byPod($podId)
            ->published()
            ->with(['pod', 'tenant', 'product'])
            ->latest()
            ->paginate($perPage);
    }

    public function getPostsForTenant(int $tenantId, int $perPage = 20): LengthAwarePaginator
    {
        return GrowthPost::where('tenant_id', $tenantId)
            ->published()
            ->with(['pod', 'product'])
            ->latest()
            ->paginate($perPage);
    }

    public function search(string $query, ?int $podId = null): LengthAwarePaginator
    {
        $queryBuilder = GrowthPost::published()
            ->where('title', 'like', "%{$query}%")
            ->orWhere('caption', 'like', "%{$query}%");

        if ($podId) {
            $queryBuilder->where('pod_id', $podId);
        }

        return $queryBuilder->with(['pod', 'tenant', 'product'])
            ->latest()
            ->paginate(20);
    }

    public function getTrending(int $limit = 10): LengthAwarePaginator
    {
        return GrowthPost::published()
            ->with(['pod', 'tenant'])
            ->orderBy('likes', 'desc')
            ->limit($limit)
            ->get();
    }

    public function toggleLike(int $postId, int $userId): bool
    {
        return GrowthPost::toggleLike($postId, $userId);
    }

    public function hasUserLiked(int $postId, int $userId): bool
    {
        return GrowthPostLike::where('post_id', $postId)
            ->where('user_id', $userId)
            ->exists();
    }

    public function addComment(array $data): GrowthPostComment
    {
        return GrowthPostComment::create($data);
    }

    public function getComments(int $postId, int $perPage = 20): LengthAwarePaginator
    {
        return GrowthPostComment::where('post_id', $postId)
            ->approved()
            ->with('user')
            ->latest()
            ->paginate($perPage);
    }

    public function addShare(int $postId, int $userId, ?string $platform = null): GrowthPostShare
    {
        return GrowthPostShare::create([
            'post_id' => $postId,
            'tenant_id' => auth()->user()->tenant_id,
            'user_id' => $userId,
            'platform' => $platform,
        ]);
    }

    public function shareCount(int $postId): int
    {
        return GrowthPostShare::where('post_id', $postId)->count();
    }

    public function likeCount(int $postId): int
    {
        return GrowthPostLike::where('post_id', $postId)->count();
    }

    public function commentCount(int $postId): int
    {
        return GrowthPostComment::where('post_id', $postId)
            ->where('status', 'approved')
            ->count();
    }
}