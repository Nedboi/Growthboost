<?php

namespace App\Http\Controllers\User\Mobile;

use App\Enums\PlanDuration;
use App\Enums\PostType;
use App\Enums\StatusEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\SocialPostRequest;
use App\Models\Content;
use App\Models\ContentPlan;
use App\Models\ContentPlanItem;
use App\Models\Growth\JointCampaign;
use App\Models\MediaPlatform;
use App\Models\Product;
use App\Models\SocialAccount;
use App\Traits\PostManager;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * Screen 2 — Create menu and creation workflows (mobile).
 *
 * Every tile opens a real, functional workflow backed by the existing
 * services: social posts via PostManager (provider-confirmed publication),
 * campaigns via the joint-campaign module (no paid ads API is claimed),
 * products via the tenant commerce tables, content plans via content_plans,
 * and AI content via the existing AiService/OpenAI pipeline.
 */
class CreateController extends Controller
{
    use PostManager;

    public function index(): View
    {
        return view('user.app.create.index', [
            'meta_data' => ['title' => translate('Create')],
            'recent'    => \App\Models\SocialPost::where('user_id', auth_user('web')->id)->latest()->take(3)->get(),
        ]);
    }

    /* ------------------------------------------------------------------ *
     * Social Post
     * ------------------------------------------------------------------ */

    public function post(): View
    {
        $user       = auth_user('web');
        $subscription = $user->runningSubscription;
        $accessPlatforms = (array) ($subscription ? @$subscription->package->social_access->platform_access : []);

        $platforms = MediaPlatform::with(['file', 'accounts' => fn ($q): HasMany => $q->where('user_id', $user->id)
            ->where('subscription_id', @$subscription?->id)
            ->active()])
            ->whereIn('id', $accessPlatforms)
            ->integrated()
            ->active()
            ->get()
            ->filter(fn ($platform) => $platform->accounts->isNotEmpty());

        $canSchedule = $subscription && $subscription->package
            && @$subscription->package->social_access->schedule_post == StatusEnum::true->status();

        return view('user.app.create.post', [
            'meta_data'    => ['title' => translate('New Social Post')],
            'platforms'    => $platforms,
            'contents'     => Content::where('user_id', $user->id)->text()->get(),
            'canSchedule'  => $canSchedule,
            'postTypes'    => [
                PostType::FEED->value  => translate('Feed post'),
                PostType::REELS->value => translate('Reel / short video'),
                PostType::STORY->value => translate('Story'),
                PostType::SHORTS->value=> translate('Short'),
            ],
        ]);
    }

    public function storePost(SocialPostRequest $request): RedirectResponse
    {
        $user         = auth_user('web');
        $subscription = $user->runningSubscription;

        if (!$subscription || !$subscription->package) {
            return back()->with(response_status('An active subscription is required to publish posts.', 'error'));
        }

        // Schedule access gate — strip scheduling when the package lacks it.
        $canSchedule = @$subscription->package->social_access->schedule_post == StatusEnum::true->status();
        if ($request->filled('schedule_date') && !$canSchedule) {
            $request->merge(['schedule_date' => null]);
        }

        $remaining = (int) ($subscription->remaining_post_balance ?? 0);
        if ($remaining !== PlanDuration::value('UNLIMITED') && $remaining <= 0) {
            return back()->with(response_status(
                'Insufficient post balance. Please renew your plan to create posts.',
                'error'
            ))->withInput();
        }

        $response = $this->savePost($request->except(['_token']), null, $user);

        return redirect()->route('user.content.index')
            ->with(response_status(Arr::get($response, 'message', translate('Posts created.'))));
    }

    /* ------------------------------------------------------------------ *
     * Campaign (joint-campaign planning module — no paid ads API)
     * ------------------------------------------------------------------ */

    public function campaign(): View
    {
        $user = auth_user('web');

        return view('user.app.create.campaign', [
            'meta_data' => ['title' => translate('New Campaign')],
            'objectives' => [
                JointCampaign::TYPE_CROSS_PROMOTION => translate('Cross-promotion with other sellers'),
                JointCampaign::TYPE_BUNDLE          => translate('Bundle deal'),
                JointCampaign::TYPE_AFFILIATE      => translate('Affiliate push'),
                JointCampaign::TYPE_JOINT_MARKETING => translate('Joint marketing'),
                JointCampaign::TYPE_CO_BRANDED     => translate('Co-branded launch'),
                JointCampaign::TYPE_AUDIENCE_EXCHANGE => translate('Audience exchange'),
            ],
            'platforms' => ['instagram', 'facebook', 'tiktok', 'whatsapp', 'x'],
            'products'  => Product::forTenant((int) $user->tenant_id)->active()->latest()->take(20)
                ->get(['id', 'name', 'price', 'currency', 'images']),
            'existing'  => JointCampaign::withCount('members')->where('created_by', $user->id)->latest()->take(5)->get(),
            'currencies' => ['NGN', 'USD', 'EUR', 'GHS'],
        ]);
    }

    public function storeCampaign(Request $request): RedirectResponse
    {
        $user = auth_user('web');

        $validated = $request->validate([
            'title'              => 'required|string|max:255',
            'description'        => 'nullable|string|max:2000',
            'campaign_type'      => 'required|in:audience_exchange,cross_promotion,bundle,affiliate,joint_marketing,co_branded',
            'industry'           => 'required|string|max:100',
            'budget_per_business' => 'required|numeric|min:0|max:100000000',
            'minimum_businesses' => 'required|integer|min:2|max:100',
            'maximum_businesses' => 'required|integer|min:2|max:1000',
            'platforms'          => 'nullable|array',
            'platforms.*'        => 'string|max:40',
            'start_date'         => 'nullable|date',
            'end_date'           => 'nullable|date|after_or_equal:start_date',
            'success_criteria'   => 'nullable|string|max:1000',
            'currency'           => 'sometimes|in:USD,EUR,NGN,GHS',
            'product_ids'        => 'nullable|array',
            'product_ids.*'      => 'integer|exists:products,id',
        ]);

        if ((int) $validated['maximum_businesses'] < (int) $validated['minimum_businesses']) {
            return back()->with(response_status('Maximum businesses must be greater than or equal to minimum.', 'error'))
                ->withInput();
        }

        $productIds = array_map('intval', $validated['product_ids'] ?? []);
        if ($productIds) {
            $owned = Product::forTenant((int) $user->tenant_id)->whereIn('id', $productIds)->count();
            if ($owned !== count($productIds)) {
                return back()->with(response_status('One or more selected products are not available.', 'error'))
                    ->withInput();
            }
        }

        $campaign = JointCampaign::create([
            'title'               => $validated['title'],
            'description'         => $validated['description'] ?? null,
            'campaign_type'       => $validated['campaign_type'],
            'industry'            => $validated['industry'],
            'budget_per_business' => $validated['budget_per_business'],
            'minimum_businesses'  => $validated['minimum_businesses'],
            'maximum_businesses'  => $validated['maximum_businesses'],
            'campaign_status'     => JointCampaign::STATUS_PENDING,
            'platforms'           => array_values($validated['platforms'] ?? []),
            'schedule'            => array_filter([
                'start_date'  => $validated['start_date'] ?? null,
                'end_date'    => $validated['end_date'] ?? null,
                'product_ids' => $productIds ?: null,
            ]),
            'success_criteria'    => $validated['success_criteria'] ?? null,
            'currency'            => $validated['currency'] ?? 'USD',
            'created_by'          => $user->id,
        ]);

        return redirect()->route('user.growth-network.campaigns.show', $campaign)
            ->with(response_status('Campaign plan created. It stays in draft until other businesses join.'));
    }

    /* ------------------------------------------------------------------ *
     * Product shortcut → the store product form (single source of truth)
     * ------------------------------------------------------------------ */

    public function product(): RedirectResponse
    {
        return redirect()->route('user.store.product.create');
    }

    /* ------------------------------------------------------------------ *
     * Content Plan
     * ------------------------------------------------------------------ */

    public function plan(): View
    {
        $user = auth_user('web');

        return view('user.app.create.plan', [
            'meta_data'  => ['title' => translate('Content Plan')],
            'plans'      => ContentPlan::with('items')->where('user_id', $user->id)->latest()->take(10)->get(),
            'frequencies'=> [
                'daily'       => ['label' => translate('Daily'), 'step' => 1],
                'every_2_days'=> ['label' => translate('Every 2 days'), 'step' => 2],
                'weekly'      => ['label' => translate('Weekly'), 'step' => 7],
            ],
            'platforms'  => ['instagram', 'facebook', 'tiktok', 'whatsapp', 'x'],
        ]);
    }

    public function storePlan(Request $request): RedirectResponse
    {
        $user = auth_user('web');

        $validated = $request->validate([
            'title'        => 'required|string|max:255',
            'frequency'    => 'required|in:daily,every_2_days,weekly',
            'platforms'    => 'required|array|min:1',
            'platforms.*'  => 'string|max:40',
            'start_date'   => 'required|date',
            'generate_count' => 'nullable|integer|min:0|max:31',
            'themes'       => 'nullable|string|max:4000',
            'items'        => 'nullable|array',
            'items.*.scheduled_date' => 'required|date',
            'items.*.theme'          => 'nullable|string|max:500',
            'items.*.platform'       => 'nullable|string|max:40',
        ]);

        $plan = DB::transaction(function () use ($validated, $user) {
            $plan = ContentPlan::create([
                'tenant_id'  => $user->tenant_id,
                'user_id'    => $user->id,
                'title'      => $validated['title'],
                'frequency'  => $validated['frequency'],
                'platforms'  => array_values($validated['platforms']),
                'start_date' => $validated['start_date'],
                'status'     => 'active',
            ]);

            $steps = ['daily' => 1, 'every_2_days' => 2, 'weekly' => 7];
            $step  = $steps[$validated['frequency']] ?? 1;
            $themes = array_values(array_filter(array_map('trim', explode("\n", (string) ($validated['themes'] ?? '')))));
            $count  = (int) ($validated['generate_count'] ?? 0);

            for ($i = 0; $i < $count; $i++) {
                $plan->items()->create([
                    'scheduled_date' => \Carbon\Carbon::parse($validated['start_date'])->addDays($i * $step),
                    'theme'          => $themes ? $themes[$i % count($themes)] : null,
                    'platform'       => $validated['platforms'][$i % count($validated['platforms'])],
                    'status'         => 'planned',
                ]);
            }

            foreach (($validated['items'] ?? []) as $item) {
                $plan->items()->create([
                    'scheduled_date' => $item['scheduled_date'],
                    'theme'          => $item['theme'] ?? null,
                    'platform'       => $item['platform'] ?? ($validated['platforms'][0] ?? null),
                    'status'         => 'planned',
                ]);
            }

            return $plan;
        });

        return redirect()->route('user.create.plan')
            ->with(response_status('Content plan "' . $plan->title . '" saved with ' . $plan->items()->count() . ' items.'));
    }

    public function planItemUpdate(Request $request): RedirectResponse
    {
        $user = auth_user('web');
        $request->validate([
            'item_id'        => 'required|integer|exists:content_plan_items,id',
            'scheduled_date' => 'required|date',
            'theme'          => 'nullable|string|max:500',
            'platform'       => 'nullable|string|max:40',
        ]);

        $item = ContentPlanItem::findOrFail($request->input('item_id'));
        $plan = ContentPlan::findOrFail($item->content_plan_id);
        abort_unless((int) $plan->user_id === (int) $user->id, 403);

        $item->update([
            'scheduled_date' => $request->input('scheduled_date'),
            'theme'          => $request->input('theme'),
            'platform'       => $request->input('platform'),
        ]);

        return back()->with(response_status('Plan item updated.'));
    }

    public function planItemDestroy(Request $request): RedirectResponse
    {
        $user = auth_user('web');
        $request->validate(['item_id' => 'required|integer|exists:content_plan_items,id']);

        $item = ContentPlanItem::findOrFail($request->input('item_id'));
        $plan = ContentPlan::findOrFail($item->content_plan_id);
        abort_unless((int) $plan->user_id === (int) $user->id, 403);

        $item->delete();

        return back()->with(response_status('Plan item removed.'));
    }

    /* ------------------------------------------------------------------ *
     * AI Content — generate via the existing AiService, save as Content
     * ------------------------------------------------------------------ */

    public function ai(): View
    {
        $user = auth_user('web');
        $subscription = $user->runningSubscription;

        return view('user.app.create.ai', [
            'meta_data'      => ['title' => translate('AI Content')],
            'saved'          => Content::where('user_id', $user->id)->text()->latest()->take(20)->get(),
            'tones'          => config('settings.ai_default_tone', []),
            'creativities'   => array_values(config('settings.default_creativity', [])),
            'remainingWords' => (int) ($subscription?->remaining_word_balance ?? 0),
        ]);
    }
}
