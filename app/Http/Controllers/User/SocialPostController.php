<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Enums\PlanDuration;
use App\Enums\StatusEnum;
use App\Http\Requests\SocialPostRequest;
use App\Models\Admin\Category;
use App\Models\AiTemplate;
use App\Models\Content;
use App\Models\MediaPlatform;
use App\Models\Package;
use App\Models\SocialAccount;
use App\Models\SocialPost;
use App\Traits\ModelAction;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Traits\AccountManager;
use App\Traits\Fileable;
use App\Traits\PostManager;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;


class SocialPostController extends Controller
{

    use ModelAction , AccountManager ,PostManager, Fileable;
    protected  $user ,$subscription , $accessPlatforms ,$remainingPost ,$templates;


    public function __construct(){

        $this->middleware(function ($request, $next) {

            $this->user                   = auth_user('web');
            $this->subscription           = $this->user->runningSubscription;
            $this->accessPlatforms        = (array) ($this->subscription ? @$this->subscription->package->social_access->platform_access : []);
            $this->remainingPost          = (int) ($this->subscription ? @$this->subscription->remaining_post_balance : 0);

            $templateAccess               = $this->subscription ? (array)subscription_value($this->subscription,"template_access",true) :[];
            $imageTemplateAccess          = $this->subscription ? (array)subscription_value($this->subscription,"image_template_access",true) :[];
            $videoTemplateAccess          = $this->subscription ? (array)subscription_value($this->subscription,"video_template_access",true) :[];

            $allTemplateAccess            = array_merge($templateAccess  , $imageTemplateAccess , $videoTemplateAccess);

            $this->templates              = AiTemplate::whereIn('id',$allTemplateAccess)->get();
            return $next($request);
        });
    }






    /**
     * Social post list
     *
     * @return View
     */
    public function list() :View{

        return view('user.social.post.list',[
            'meta_data'       => $this->metaData(['title'=> translate("Social Post List")]),
            'posts'           => SocialPost::with(['user','account','account.platform','account.platform.file'])
                                        ->where("user_id",$this->user->id)
                                        ->filter(["status",'account:account_id'])
                                        ->date()
                                        ->latest()
                                        ->paginate(paginateNumber())
                                        ->appends(request()->all()),

            'accounts'        =>  SocialAccount::where("user_id",$this->user->id)->get()

        ]);

    }





    /**
     * Create a new post
     *
     * @return View
     */
    public function create(): View
    {
                $platforms = MediaPlatform::with(['file' ,'accounts' => fn($q):HasMany =>
                         $q->where('user_id',$this->user->id)
                                    ->where('subscription_id', @$this->subscription?->id)
                                    ->active()
                    ])
                    ->whereIn('id',(array)$this->accessPlatforms)
                    ->integrated()
                    ->active()
                    ->get();



        $accounts                   = $platforms->flatMap(fn(MediaPlatform $platform) : Collection =>  $platform->accounts);
        $accessCategories           = (array)@$this->templates->pluck('category_id')->unique()->toArray();

        return view('user.social.post.create',[

            'meta_data'                 => $this->metaData(['title'=> translate("Create Post")]),
            'accounts'                  => $accounts,
            'platforms'                 => $platforms,
            'contents'                  => Content::where("user_id",$this->user->id)->text()->get(),
            'categories'                => Category::template()
                                            ->doesntHave('parent')
                                            ->whereIn('id',$accessCategories)
                                            ->get(),
            'templates'                 =>     $this->templates,
            'gallery_contents'          => Content::where("user_id",$this->user->id)->image()->get(),
            'video_gallery_contents'    => Content::where("user_id",$this->user->id)->video()->get(),


        ]);
    }


    /**
     * store a new post
     * @param SocialPostRequest $request
     * @return RedirectResponse
     */
    public function store(SocialPostRequest $request) :RedirectResponse{


        $status   = false ;
        $message  = translate("Unable to create a new post: Insufficient subscription balance. Please subscribe a new plan to proceed with the post creation process. Thank you");
        $schedule = false;

        if($this->subscription->package){
            $package = $this->subscription->package;
            if(@$package->social_access->schedule_post == StatusEnum::true->status()) $schedule = true;
        }
        if($request->input("schedule_date") && !$schedule ) $request->merge(['schedule_date' => null]);

        if($this->checkRemainingPost()){
            $status   = true ;
            $response = $this->savePost( request : $request->except(['_token']) ,user  : $this->user);
            $message  = Arr::get($response, 'message', $message);

            // Product-post workflow (Mode B): only when explicitly requested.
            if ($request->boolean('publish_as_product')) {
                $productNote = $this->handleProductPost($request, (array) Arr::get($response, 'post_ids', []));
                if ($productNote) {
                    $message .= ' ' . $productNote;
                }
            }
        }
        return back()->with( $status?'success':'error', $message);
    }

    /**
     * Create the Nazmart product linkage for a product post and queue the
     * canonical product creation. Social publication continues through the
     * normal pipeline; per-channel outcomes are recorded there. This method
     * never claims product success — the queued job records the real result.
     */
    protected function handleProductPost(SocialPostRequest $request, array $postIds): ?string
    {
        if (! config('nazmart.product_post_enabled')) {
            return translate('Product publishing is currently disabled; the post was published without creating a product.');
        }

        if (! $this->user->tenant_id) {
            return translate('Your account has no business workspace linked, so no product was created.');
        }

        $storeLink = \App\Models\Nazmart\NazmartStoreLink::where('tenant_id', $this->user->tenant_id)
            ->where('user_id', $this->user->id)
            ->where('status', \App\Models\Nazmart\NazmartStoreLink::STATUS_ACTIVE)
            ->latest()
            ->first();

        if (! $storeLink) {
            return translate('No active store is linked to your account yet. Create a store first to publish products.');
        }

        $productLink = \App\Models\Nazmart\NazmartProductLink::create([
            'tenant_id' => $this->user->tenant_id,
            'nazmart_store_link_id' => $storeLink->id,
            'social_post_id' => $postIds[0] ?? null,
            'payload' => [
                'name' => (string) $request->input('product_name'),
                'price' => (float) $request->input('product_price'),
                'sale_price' => $request->input('product_sale_price') !== null ? (float) $request->input('product_sale_price') : null,
                'summary' => $request->input('product_summary'),
                'description' => $request->input('product_description'),
                // Multi-channel posts create one SocialPost row per channel;
                // keep the full set so per-channel outcomes can be recorded.
                'social_post_ids' => array_values($postIds),
                // First post image becomes the product SEO/social image in
                // Nazmart (MetaInfo); see PublishNazmartProductJob. Marketing
                // imagery only — never inventory, price, or stock.
                'image_url' => $this->resolveProductPostImageUrl($postIds, (array) $request->input('files', [])),
            ],
            'sync_status' => \App\Models\Nazmart\NazmartProductLink::SYNC_PENDING,
        ]);

        \App\Jobs\Nazmart\PublishNazmartProductJob::dispatch($productLink->id);

        return translate('Product creation in your store has been queued. Its status and URL appear on the store dashboard.');
    }

    /**
     * Resolve the first post image for a product post (for the Nazmart SEO/
     * social meta image). Best-effort, never throws: a missing image must not
     * block the product creation — the job still runs without it.
     *
     * Sources, in order: persisted File row of the first created post, then
     * any gallery `Content` reference passed from the composer.
     */
    protected function resolveProductPostImageUrl(array $postIds, array $requestFiles = []): ?string
    {
        try {
            $firstId = $postIds[0] ?? null;
            if ($firstId) {
                $post = \App\Models\SocialPost::with('file')->find($firstId);
                $file = $post?->file?->first();
                if ($file) {
                    $url = $this->getimageURL($file, 'post');
                    if (is_string($url) && str_starts_with($url, 'http') && ! str_contains($url, 'default/default.jpg')) {
                        return $url;
                    }
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('[nazmart] product post image skipped', [
                'post_ids' => $postIds,
                'error' => $e->getMessage(),
            ]);
        }

        return null;
    }


    public function checkRemainingPost() :bool{
        return ($this->remainingPost == PlanDuration::value('UNLIMITED') ||
                    $this->remainingPost > 0 ) ?  true : false  ;
    }


    /**
     * show a new post
     *
     * @param string $uid
     *
     * @return View
     */
    public function show(string $uid) :View
    {
        $post  = SocialPost::with(['file','user','admin','account','account.platform','account.platform.file'])
                                        ->where("uid",$uid)
                                        ->where('user_id',$this->user->id)
                                        ->firstOrfail();
        return view('user.social.post.show',[
            'meta_data'       => $this->metaData(['title'=> translate("Show Post")]),
            'post'            => $post,

        ]);
    }


    public function destroy(string $id) :RedirectResponse {
        $post  = SocialPost::with(['file','user','account','account.platform','account.platform.file'])
                                                ->where('user_id',$this->user->id)
                                                ->where("id",$id)
                                                ->firstOrfail();
        foreach($post->file as $file){
            $this->unlink(
                location    : config("settings")['file_path']['post']['path'],
                file        : $file
            );
        }
        $post->delete();
        $response =  response_status('Item deleted successfully');
        return  back()->with($response);
    }


}
