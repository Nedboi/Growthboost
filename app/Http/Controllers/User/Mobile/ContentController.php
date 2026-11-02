<?php

namespace App\Http\Controllers\User\Mobile;

use App\Enums\PostStatus;
use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Traits\PostManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;

/**
 * Screen 3 — Content management (mobile).
 *
 * Lists the authenticated user's real social posts with status/account
 * filters and search, and mutates them through the existing publishing
 * pipeline (PostManager). publishPost() only marks SUCCESS after the
 * provider confirms — we never fake a published state.
 */
class ContentController extends Controller
{
    use PostManager;

    /** Legacy PostStatus values used by social_posts.status (string enum). */
    protected const STATUS_MAP = [
        'scheduled' => 'SCHEDULE',
        'published' => 'SUCCESS',
        'drafts'    => 'PENDING',
        'failed'    => 'FAILED',
    ];

    public function index(Request $request): View
    {
        $user = auth_user('web');

        $status  = (string) $request->input('status', 'all');
        $account = $request->input('account');
        $search  = trim((string) $request->input('q'));

        $counts = ['all' => SocialPost::where('user_id', $user->id)->count()];
        foreach (self::STATUS_MAP as $key => $postStatus) {
            $counts[$key] = SocialPost::where('user_id', $user->id)
                ->where('status', strval(PostStatus::value($postStatus, true)))
                ->count();
        }

        $query = SocialPost::with(['account.platform', 'file', 'postAnalytic'])
            ->where('user_id', $user->id);

        if (isset(self::STATUS_MAP[$status])) {
            $query->where('status', strval(PostStatus::value(self::STATUS_MAP[$status], true)));
        }

        if ($account !== null && $account !== '') {
            $query->where('account_id', (int) $account);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('content', 'like', "%{$search}%")
                    ->orWhere('link', 'like', "%{$search}%");
            });
        }

        $posts = $query->latest()->paginate(15)->appends($request->query());

        return view('user.app.content', [
            'meta_data' => ['title' => translate('Content')],
            'posts'     => $posts,
            'counts'    => $counts,
            'status'    => $status,
            'account'   => $account !== null && $account !== '' ? (int) $account : null,
            'search'    => $search,
            'accounts'  => SocialAccount::with('platform')->where('user_id', $user->id)->get(),
        ]);
    }

    /** Edit form for text / link / schedule. */
    public function edit(Request $request, int $postId): View
    {
        return view('user.app.content_edit', [
            'meta_data'   => ['title' => translate('Edit Content')],
            'post'        => $this->ownedPost($postId),
            'canSchedule' => $this->canSchedule(),
        ]);
    }

    public function update(Request $request, int $postId): RedirectResponse
    {
        $post = $this->ownedPost($postId);

        $validated = $request->validate([
            'content'       => 'nullable|string|max:5000',
            'link'          => 'nullable|url|max:2000',
            'schedule_date' => 'nullable|date',
        ]);

        if ($request->filled('schedule_date') && !$this->canSchedule()) {
            return back()->with(response_status('Your plan does not include scheduled publishing.', 'error'));
        }

        $post->content = $validated['content'] ?? $post->content;
        $post->link    = $validated['link'] ?? $post->link;

        if (!empty($validated['schedule_date'])) {
            if (strtotime($validated['schedule_date']) <= time()) {
                return back()->with(response_status('Schedule date must be in the future.', 'error'))->withInput();
            }
            $post->schedule_time = $validated['schedule_date'];
            $post->is_scheduled  = '1';
            $post->status        = strval(PostStatus::value('SCHEDULE', true));
        } elseif ($request->has('schedule_date') && ($validated['schedule_date'] ?? null) === null
            && $post->status === strval(PostStatus::value('SCHEDULE', true))) {
            $post->schedule_time = null;
            $post->is_scheduled  = '0';
            $post->status        = strval(PostStatus::value('PENDING', true));
        }

        $post->save();

        return redirect()->route('user.content.index')
            ->with(response_status('Content updated successfully.'));
    }

    /** Duplicate a post into a fresh queued draft. */
    public function duplicate(int $postId): RedirectResponse
    {
        $post = $this->ownedPost($postId);

        try {
            $clone = $post->replicate();
            $clone->uid               = null; // regenerated by the model hook
            $clone->status            = strval(PostStatus::value('PENDING', true));
            $clone->is_scheduled      = '0';
            $clone->schedule_time     = null;
            $clone->platform_response = null;
            $clone->save();

            foreach ($post->file as $file) {
                $copy = $file->replicate();
                $copy->fileable_id = $clone->id;
                $copy->save();
            }

            return redirect()->route('user.content.index')
                ->with(response_status('Post duplicated as a draft.'));
        } catch (\Throwable $e) {
            Log::warning('Content duplicate failed', ['post_id' => $post->id, 'error' => $e->getMessage()]);

            return back()->with(response_status('Could not duplicate this post. Please try again.', 'error'));
        }
    }

    /** Persist a new schedule date/time for an existing post. */
    public function schedule(Request $request, int $postId): RedirectResponse
    {
        $post = $this->ownedPost($postId);

        $request->validate([
            'schedule_date' => 'required|date|after:now',
        ]);

        if (!$this->canSchedule()) {
            return back()->with(response_status('Your plan does not include scheduled publishing.', 'error'));
        }

        $post->schedule_time = $request->input('schedule_date');
        $post->is_scheduled  = '1';
        $post->status        = strval(PostStatus::value('SCHEDULE', true));
        $post->save();

        return back()->with(response_status('Post scheduled successfully.'));
    }

    /**
     * Publish immediately through the real provider pipeline.
     * SUCCESS is only set once the provider confirms the publication.
     */
    public function publish(int $postId): RedirectResponse
    {
        $post = $this->ownedPost($postId);

        if (!$post->account) {
            return back()->with(response_status('The connected account for this post no longer exists.', 'error'));
        }

        if ($post->status === strval(PostStatus::value('SUCCESS', true))) {
            return back()->with(response_status('This post is already published.', 'error'));
        }

        return $this->dispatchPublication($post);
    }

    /** Retry a failed publication through the real provider pipeline. */
    public function retry(int $postId): RedirectResponse
    {
        $post = $this->ownedPost($postId);

        if ($post->status !== strval(PostStatus::value('FAILED', true))) {
            return back()->with(response_status('Only failed posts can be retried.', 'error'));
        }

        if (!$post->account) {
            return back()->with(response_status('The connected account no longer exists. Reconnect it first.', 'error'));
        }

        return $this->dispatchPublication($post);
    }

    protected function dispatchPublication(SocialPost $post): RedirectResponse
    {
        try {
            $this->publishPost($post);
            $post = $post->fresh();
        } catch (\Throwable $e) {
            Log::warning('Manual publish failed', ['post_id' => $post->id, 'error' => $e->getMessage()]);

            return back()->with(response_status('Publishing failed: '.$e->getMessage(), 'error'));
        }

        if ($post->status === strval(PostStatus::value('SUCCESS', true))) {
            return back()->with(response_status('Post published successfully.'));
        }

        $providerMessage = Arr::get((array) $post->platform_response, 'message', translate('The provider rejected the publication.'));

        return back()->with(response_status('Publication failed: '.$providerMessage, 'error'));
    }

    /** Ownership guard — never trust route ids alone. */
    protected function ownedPost(int $postId): SocialPost
    {
        $post = SocialPost::find($postId);
        abort_unless($post && (int) $post->user_id === (int) auth_user('web')->id, 403);

        return $post;
    }

    /** Mirror of the package schedule gate used by SocialPostController. */
    protected function canSchedule(): bool
    {
        $subscription = auth_user('web')->runningSubscription;
        if (!$subscription || !$subscription->package) {
            return false;
        }

        return @$subscription->package->social_access->schedule_post == \App\Enums\StatusEnum::true->status();
    }
}
