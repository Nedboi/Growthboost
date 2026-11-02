<?php

namespace App\Traits;

use App\Enums\FileKey;
use App\Enums\PlanDuration;
use App\Enums\PostStatus;
use App\Enums\PostType;
use App\Enums\StatusEnum;
use App\Jobs\SocialPostJob;
use App\Models\Admin;
use App\Models\Core\File;
use App\Models\MediaPlatform;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use App\Traits\Fileable;
trait PostManager
{

    use Fileable;

    /**
     * Save a post
     *
     * @return array
     */
    protected function savePost(array $request , ? Admin $admin =  null  ,? User $user = null ) :array{

        $accounts     = SocialAccount::with(['platform'])
                                       ->whereIn('id',Arr::get($request,"account_id", []))
                                       ->get();

        $scheduleTime = Arr::get($request,"schedule_date", null);


        $files        = Arr::get($request,"files", []);
        $postTypes    = Arr::get($request,"post_type", []);
        $createdPostIds = [];

        DB::transaction(function() use ($request ,$admin ,$user ,$accounts ,$scheduleTime ,$files ,$postTypes , &$createdPostIds ) {

            foreach($accounts as $account){

                $post                     = new SocialPost();
                $post->account_id         = $account->id;
                $post->platform_id        = $account->platform_id;
                $post->subscription_id    = $user ? $user->runningSubscription->id : null;
                $post->user_id            = $user ? $user->id : null;
                $post->admin_id           = $admin ? $admin->id : null;
                $post->content            = Arr::get($request,"text", []);
                $post->link               = Arr::get($request,"link", []);
                $post->is_scheduled       = $scheduleTime ? StatusEnum::true->status() : StatusEnum::false->status() ;
                $post->schedule_time      = $scheduleTime;
                $post->status             = strval($scheduleTime ? PostStatus::value('SCHEDULE',true): PostStatus::value('PENDING',true));
                $post->post_type          = Arr::get($postTypes ,@$account->platform->slug ,strval(PostType::value("FEED",true)));
                $post->save();

                $createdPostIds[] = $post->id;


                try {
                    foreach($files as $file){
                        $this->saveFile($post ,$this->storeFile(
                            file        : $file,
                            location    : config("settings")['file_path']['post']['path'],
                         )
                         , FileKey::POST_FILE->value);

                    }
                } catch (\Throwable $th) {

                }


            }

            $totalPost  = count($accounts);
            if($totalPost > 0 && $user ){
                $this->generateCreditLog(
                    user        : $user,
                    trxType     : Transaction::$MINUS,
                    balance     : $totalPost,
                    postBalance : (int)$user->runningSubscription->remaining_post_balance,
                    details     : count($accounts) . ' social post created',
                    remark      : t2k("post_balance"),
                );
                if( (int)$user->runningSubscription->remaining_post_balance != PlanDuration::value('UNLIMITED')){
                    @$user->runningSubscription->decrement('remaining_post_balance',$totalPost);
                }
            }
        });


        return [
            'status'     => true,
            'message'    => translate('Successfully created posts. Refer to the logs for more information'),
            // Backward-compatible addition: ids of the posts created in this
            // call, used by the product-post workflow for association.
            'post_ids'   => $createdPostIds,
        ];


    }



    /**
     * publish a post
     *
     * @param SocialPost $post
     * @return void
     */
    public function publishPost(SocialPost $post) :void{

        $account = $post->account;

        if(!$account) return;

        $class        = 'App\\Http\\Services\\Account\\'.$account->platform->slug.'\\Account';
        $service      =  new  $class();

        $response     = $service->send($post);

        $is_success   = Arr::get($response,'status' ,false);
        $post->status =  strval($is_success ? PostStatus::value('SUCCESS') : PostStatus::value('FAILED'));
        $post->platform_response  = $response;
        $post->save();

        if ($is_success) {
            $this->dispatchPodPublishedEvent($post);
        }

        // GrowthBoost <-> Nazmart: record the per-channel outcome on linked product posts.
        $this->recordNazmartChannelStatus($post, (bool) $is_success, $response);

        if(!$is_success
            && $post->user
            && (int)$post->user->runningSubscription->remaining_post_balance != PlanDuration::value('UNLIMITED')){
            $user = $post->user;
            $this->generateCreditLog(
                user        : $post->user,
                trxType     : Transaction::$PLUS,
                balance     : 1,
                postBalance : (int)$user->runningSubscription->remaining_post_balance,
                details     : 'Failed to post in '.$account->name." 1 Credit return to user post balance",
                remark      : t2k("post_balance"),
            );
            @$user->runningSubscription->increment('remaining_post_balance',1);
        }


    }

    protected function dispatchPodPublishedEvent(SocialPost $post): void
    {
        try {
            $fresh = $post->fresh(['account.platform']);
            if (! $fresh || ! $fresh->account || ! $fresh->account->platform) {
                return;
            }
            $platform = strtolower((string) $fresh->account->platform->slug);
            if ($platform === '') {
                return;
            }
            $permalink = \App\Services\Pod\PodCommunityService::resolvePermalink($fresh);
            $externalId = \App\Services\Pod\PodCommunityService::resolveExternalId($fresh);
            \App\Events\Pod\SocialPostPublished::dispatch(
                userId: (int) $fresh->user_id,
                tenantId: $fresh->tenant_id ? (int) $fresh->tenant_id : null,
                socialAccountId: (int) $fresh->account_id,
                platform: $platform,
                socialPostId: (int) $fresh->id,
                externalPostId: $externalId,
                permalink: $permalink,
                caption: is_string($fresh->content) ? mb_substr($fresh->content, 0, 500) : null,
                media: null,
                publishedAt: optional($fresh->updated_at)->toDateTimeString(),
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('POD dispatch skipped', ['post_id' => $post->id ?? null, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Resolve the Nazmart product link for a (possibly multi-channel) post.
     * The first post id lives in `social_post_id`; additional channels are in
     * `payload.social_post_ids`. Best-effort lookup — returns null when this
     * post is not part of a product post.
     */
    protected function findNazmartProductLinkForPost(int $postId): ?\App\Models\Nazmart\NazmartProductLink
    {
        $linkClass = \App\Models\Nazmart\NazmartProductLink::class;

        return $linkClass::where('social_post_id', $postId)
            ->orWhere(function ($query) use ($postId) {
                $query->where('payload', 'like', '%social_post_ids%')
                    ->where('payload', 'like', '%"' . $postId . '"%');
            })
            ->first();
    }

    protected function recordNazmartChannelStatus(SocialPost $post, bool $isSuccess, mixed $response): void
    {
        try {
            $linkClass = \App\Models\Nazmart\NazmartProductLink::class;
            if (! class_exists($linkClass)) {
                return;
            }
            // Multi-channel posts create one SocialPost row per channel: the
            // first id lives in `social_post_id`, the full set in
            // `payload.social_post_ids`. A direct column lookup misses
            // channels 2..N, so fall back to the payload set.
            $link = $linkClass::where('social_post_id', $post->id)->first();
            if (! $link) {
                $link = $this->findNazmartProductLinkForPost($post->id);
                if (! $link) {
                    return;
                }
            }
            $platform = strtolower((string) ($post->account->platform->slug ?? ''));
            if ($platform === '') {
                return;
            }
            $url = is_array($response) ? (string) (Arr::get($response, 'url') ?? '') : '';
            $link->recordChannelStatus(
                $platform . ':' . (int) $post->account_id,
                $isSuccess ? 'published' : 'failed',
                null,
                $url !== '' ? $url : null
            );
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Nazmart channel status skipped', [
                'post_id' => $post->id ?? null,
                'error' => $e->getMessage(),
            ]);
        }
    }

}
