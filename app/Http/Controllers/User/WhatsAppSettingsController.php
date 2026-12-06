<?php

namespace App\Http\Controllers\User;

use App\Http\Controllers\Controller;
use App\Models\GrowthBoostWhatsappIntegration;
use App\Models\Package;
use App\Models\Tenant;
use App\Models\TenantWhatsappSettings;
use App\Models\WhatsappConversation;
use App\Services\AI\Workforce\WorkerSettingsService;
use App\Services\WhatsApp\WhatsAppConversationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Merchant WhatsApp SaaS settings (Phase 2 + 8).
 *
 * Connect/manage the tenant's own WhatsApp Business Platform account,
 * configure AI + handoff preferences, browse conversation threads and
 * take over / release them. Everything is scoped to
 * auth_user('web')->tenant — a merchant can never see or touch another
 * tenant's connection or conversations. Secrets are stored encrypted at
 * rest (EncryptsAttributes) and are MASKED in every response.
 */
class WhatsAppSettingsController extends Controller
{
    public function __construct(
        protected WhatsAppConversationService $conversations
    ) {}

    public function index(Request $request)
    {
        $tenant = auth_user('web')->tenant;

        $connections = $tenant->whatsappConnections()->latest()->get();

        // Check WhatsApp subscription status
        $whatsappConnection = $tenant->whatsappConnections()->first();
        $hasActiveSubscription = false;
        $subscriptionExpiry = null;

        if ($whatsappConnection && $whatsappConnection->whatsapp_subscription_expires_at) {
            $expiresAt = \Carbon\Carbon::parse($whatsappConnection->whatsapp_subscription_expires_at);
            if ($expiresAt->isFuture()) {
                $hasActiveSubscription = true;
                $subscriptionExpiry = $expiresAt;
            }
        }

        $data = [
            'connections' => $connections->map(fn ($c) => $this->presentConnection($c))->values(),
            'handoffPolicies' => TenantWhatsappSettings::HANDOFF_POLICIES,
            'conversationCount' => WhatsappConversation::where('tenant_id', $tenant->id)->count(),
            'needsAiOptIn' => app(WorkerSettingsService::class)
                ->modeFor($tenant, 'whatsapp-commerce-worker') !== WorkerSettingsService::MODE_AUTO,
            'hasActiveSubscription' => $hasActiveSubscription,
            'subscriptionExpiry' => $subscriptionExpiry,
        ];

        if ($request->expectsJson()) {
            return response()->json($data);
        }

        return view('user.whatsapp.index', $data + [
            'meta_data' => ['title' => translate('WhatsApp Sales Agent')],
        ]);
    }

    /**
     * Phase 8: Merchant WhatsApp Inbox — 3-pane layout.
     *
     * LEFT: conversation list (unread/open/closed, search).
     * MIDDLE: message history for the selected conversation.
     * RIGHT: customer profile, purchase history, AI status, human assignment.
     *
     * Everything is tenant-scoped via auth_user('web')->tenant.
     */
    public function inbox(Request $request)
    {
        $tenant = auth_user('web')->tenant;

        $integration = GrowthBoostWhatsappIntegration::where('tenant_id', $tenant->id)
            ->where('connection_status', 'active')
            ->first();

        $threads = WhatsappConversation::where('tenant_id', $tenant->id)
            ->with('connection:id,phone_id,display_name,business_number')
            ->orderByDesc('last_message_at')
            ->paginate(20);

        $selectedThread = null;
        $messages = collect();
        $customerProfile = null;

        if ($request->filled('conversation_id')) {
            $selectedThread = WhatsappConversation::where('tenant_id', $tenant->id)
                ->find($request->integer('conversation_id'));

            if ($selectedThread) {
                $phone = preg_replace('/[^0-9+]/', '', (string) $selectedThread->external_customer_phone);

                $messages = DB::table('sales_conversations')
                    ->where('tenant_id', $tenant->id)
                    ->where('channel', 'whatsapp')
                    ->where(function ($q) use ($selectedThread) {
                        $q->whereJsonContains('metadata->thread_id', (string) $selectedThread->id)
                          ->orWhereJsonContains('metadata->thread_id', (int) $selectedThread->id);
                    })
                    ->orderBy('created_at', 'asc')
                    ->get()
                    ->map(function ($m) {
                        $meta = is_string($m->metadata) ? json_decode($m->metadata, true) : (array) ($m->metadata ?? []);
                        return [
                            'id' => $m->id,
                            'direction' => $meta['direction'] ?? 'outbound',
                            'message' => $m->message,
                            'created_at' => $m->created_at,
                            'message_id' => $meta['message_id'] ?? null,
                            'message_type' => $meta['type'] ?? 'text',
                            'media_url' => $meta['media_url'] ?? null,
                            'thread_id' => $meta['thread_id'] ?? null,
                        ];
                    });

                $customerProfile = User::where('tenant_id', $tenant->id)
                    ->where('phone', $phone)
                    ->first();
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'integration' => $integration?->present(),
                'threads' => $threads,
                'selected_thread' => $selectedThread,
                'messages' => $messages,
                'customer_profile' => $customerProfile,
            ]);
        }

        return view('user.whatsapp.inbox', [
            'integration' => $integration,
            'threads' => $threads,
            'selectedThread' => $selectedThread,
            'messages' => $messages,
            'customerProfile' => $customerProfile,
            'meta_data' => ['title' => translate('WhatsApp Inbox')],
        ]);
    }

    /**
     * Connect (or update) the tenant's WhatsApp Cloud API credentials.
     * Credentials are entered ONLY here — never in chat messages.
     *
     * Flow:
     * 1. Subscription gate — active WhatsApp Business subscription required.
     * 2. Save as PENDING request (not yet connected).
     * 3. Admin reviews, sets up WABA on Meta, then approves → connection goes active.
     */
    public function store(Request $request)
    {
        $tenant = auth_user('web')->tenant;

        // Check if WhatsApp subscription is active
        $connection = $tenant->whatsappConnections()->first();
        $hasActiveSubscription = false;
        if ($connection && $connection->whatsapp_subscription_expires_at) {
            $expiresAt = \Carbon\Carbon::parse($connection->whatsapp_subscription_expires_at);
            if ($expiresAt->isFuture()) {
                $hasActiveSubscription = true;
            }
        }

        if (!$hasActiveSubscription) {
            return $request->expectsJson()
                ? response()->json(['error' => translate('Please subscribe to WhatsApp Business package first before connecting.')], 403)
                : back()->with('error', translate('Please subscribe to WhatsApp Business package first before connecting.'));
        }

        $validator = Validator::make($request->all(), [
            'account_type' => 'required|string|in:profile,business,enterprise',
            'phone_id' => 'required|string|max:64',
            'phone_number' => 'required|string|max:32',
            'api_key' => 'required|string|max:500',
            'waba_id' => 'nullable|string|max:64',
            'access_token' => 'nullable|string|max:2000',
            'business_number' => 'nullable|string|max:32',
            'display_name' => 'nullable|string|max:191',
            'company_registration' => 'required|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        // Upload company registration document
        $registrationPath = null;
        if ($request->hasFile('company_registration')) {
            $registrationPath = $request->file('company_registration')->store('company-registrations', 'public');
        }

        // Save as PENDING request — admin must review and approve before connection goes live.
        $connection = $tenant->whatsappConnections()
            ->where('phone_id', $request->string('phone_id')->toString())
            ->first();

        $attributes = [
            'phone_id' => $request->string('phone_id')->toString(),
            'account_type' => $request->string('account_type'),
            'phone_number' => $request->input('phone_number'),
            'api_key' => $request->string('api_key')->toString(),
            'waba_id' => $request->input('waba_id'),
            'access_token' => $request->input('access_token'),
            'business_number' => $request->input('business_number'),
            'company_registration_path' => $registrationPath,
            'display_name' => $request->input('display_name') ?? $tenant->company_name,
            'is_connected' => false,
            'verification_status' => 'pending',
            'webhook_status' => 'pending',
            'onboarding_state' => 'onboarding_started',
            'connected_at' => null,
        ];

        if ($connection) {
            $connection->update($attributes);
        } else {
            $connection = $tenant->whatsappConnections()->create($attributes);
        }

        return $request->expectsJson()
            ? response()->json([
                'connection' => $this->presentConnection($connection->refresh()),
                'status' => 'pending_admin_review',
                'message' => translate('Your WhatsApp credentials have been submitted for admin review. You will be notified once approved.'),
            ])
            : back()->with('success', translate('Your WhatsApp credentials have been submitted for admin review. You will be notified once approved.'));
    }

    /**
     * Safely disconnect ONE connection (or the latest when no id is given):
     * mark disconnected, unsubscribe webhook status and WIPE the stored
     * secrets. Threads and message history are preserved. Tenant-scoped —
     * a foreign connection id simply does not resolve.
     */
    public function destroy(Request $request, ?int $connectionId = null)
    {
        $tenant = auth_user('web')->tenant;

        $connection = $connectionId !== null
            ? $tenant->whatsappConnections()->where('id', $connectionId)->first()
            : $tenant->whatsappConnections()->latest('id')->first();

        if (! $connection) {
            return $request->expectsJson()
                ? response()->json(['error' => 'No WhatsApp connection found.'], 404)
                : back()->with('error', translate('No WhatsApp connection found.'));
        }

        $connection->update([
            'is_connected' => false,
            'verification_status' => 'pending',
            'webhook_status' => 'unsubscribed',
            'access_token' => null,
            'api_key' => null,
        ]);

        return $request->expectsJson()
            ? response()->json(['disconnected' => true])
            : back()->with('success', translate('WhatsApp account disconnected. Credentials were removed.'));
    }

    /**
     * Merchant AI + handoff preferences for the connected number.
     * ai_enabled=false also DISABLES the commerce worker for this tenant;
     * handoff_policy=human_only keeps the worker enabled but the thread
     * gate suppresses every auto-reply on this number.
     */
    public function updateAiPreferences(Request $request)
    {
        $tenant = auth_user('web')->tenant;

        $validator = Validator::make($request->all(), [
            'ai_enabled' => 'required|boolean',
            'handoff_policy' => 'nullable|string|in:ai_first,human_only',
        ]);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $connection = $request->filled('connection_id')
            ? $tenant->whatsappConnections()->where('id', $request->integer('connection_id'))->first()
            : $tenant->whatsappConnections()->latest('id')->first();

        if (! $connection) {
            return back()->with('error', translate('Connect a WhatsApp account first.'));
        }

        $connection->update([
            'ai_enabled' => $request->boolean('ai_enabled'),
            'handoff_policy' => $request->input('handoff_policy', $connection->handoff_policy),
        ]);

        // Worker mode mirrors the merchant's explicit opt-in.
        app(WorkerSettingsService::class)->setMode(
            $tenant,
            'whatsapp-commerce-worker',
            $request->boolean('ai_enabled')
                ? WorkerSettingsService::MODE_AUTO
                : WorkerSettingsService::MODE_DISABLED
        );

        return $request->expectsJson()
            ? response()->json(['connection' => $this->presentConnection($connection->refresh())])
            : back()->with('success', translate('AI preferences updated.'));
    }

    /** Tenant-scoped conversation thread list. */
    public function conversations(Request $request)
    {
        $tenant = auth_user('web')->tenant;

        $threads = WhatsappConversation::where('tenant_id', $tenant->id)
            ->with('connection:id,phone_id,display_name,business_number')
            ->orderByDesc('last_message_at')
            ->paginate(20);

        if ($request->expectsJson()) {
            return response()->json($threads);
        }

        return view('user.whatsapp.conversations', [
            'threads' => $threads,
            'meta_data' => ['title' => translate('WhatsApp Conversations')],
        ]);
    }

    /** Take human control of a thread — AI replies stop immediately. */
    public function takeOver(Request $request, int $conversationId)
    {
        return $this->transition($request, $conversationId, 'takeOver', 'Conversation taken over. AI replies are suspended.');
    }

    /** Release a human-controlled thread back to the AI. */
    public function resumeAi(Request $request, int $conversationId)
    {
        return $this->transition($request, $conversationId, 'resumeAi', 'AI resumed for this conversation.');
    }

    /** View a single WhatsApp conversation thread with message history. */
    public function show(Request $request, int $conversationId)
    {
        $user = auth_user('web');
        $tenant = $user->tenant;

        $thread = WhatsappConversation::where('tenant_id', $tenant->id)
            ->find($conversationId);

        if (!$thread) {
            abort(404, 'Conversation not found.');
        }

        $messages = DB::table('sales_conversations')
            ->where('tenant_id', $tenant->id)
            ->where('channel', 'whatsapp')
            ->where(function ($q) use ($thread) {
                $q->whereJsonContains('metadata->thread_id', (string) $thread->id)
                  ->orWhereJsonContains('metadata->thread_id', (int) $thread->id);
            })
            ->orderBy('created_at', 'asc')
            ->get()
            ->map(function ($m) {
                $meta = is_string($m->metadata) ? json_decode($m->metadata, true) : (array) ($m->metadata ?? []);
                return [
                    'id' => $m->id,
                    'direction' => $meta['direction'] ?? 'outbound',
                    'message' => $m->message,
                    'created_at' => $m->created_at,
                    'message_id' => $meta['message_id'] ?? null,
                ];
            });

        return view('user.whatsapp.conversation_show', [
            'thread' => $thread,
            'messages' => $messages,
            'meta_data' => ['title' => translate('WhatsApp Conversation')],
        ]);
    }

    /** Send a WhatsApp message from the merchant dashboard. */
    public function sendMessage(Request $request, int $conversationId)
    {
        $user = auth_user('web');
        $tenant = $user->tenant;

        $thread = WhatsappConversation::where('tenant_id', $tenant->id)
            ->find($conversationId);

        if (!$thread) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Conversation not found.'], 404)
                : back()->with('error', 'Conversation not found.');
        }

        $validator = Validator::make($request->all(), [
            'message' => 'required|string|max:4096',
        ]);

        if ($validator->fails()) {
            return $request->expectsJson()
                ? response()->json(['errors' => $validator->errors()], 422)
                : back()->withErrors($validator);
        }

        $phone = preg_replace('/[^0-9+]/', '', (string) $thread->external_customer_phone);

        $sender = app(\App\Services\AI\Workforce\WhatsAppSender::class);
        $result = $sender->send($tenant, $phone, $request->input('message'));

        if ($result['success']) {
            return $request->expectsJson()
                ? response()->json(['status' => 'sent', 'message_id' => $result['message_id'] ?? null])
                : back()->with('success', 'Message sent.');
        }

        return $request->expectsJson()
            ? response()->json(['error' => $result['error'] ?? 'Send failed.'], 422)
            : back()->with('error', $result['error'] ?? 'Send failed.');
    }

    protected function transition(Request $request, int $conversationId, string $method, string $successMessage)
    {
        $user = auth_user('web');
        $tenant = $user->tenant;

        // Tenant-scoped lookup: foreign threads 404 (never leak existence).
        $thread = WhatsappConversation::where('tenant_id', $tenant->id)
            ->find($conversationId);

        if (! $thread) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Conversation not found.'], 404)
                : back()->with('error', translate('Conversation not found.'));
        }

        $ok = $method === 'takeOver'
            ? $this->conversations->takeOver($thread, $user)
            : $this->conversations->resumeAi($thread, $user);

        if (! $ok) {
            return $request->expectsJson()
                ? response()->json(['error' => 'Transition not allowed from the current state.', 'status' => $thread->refresh()->status], 422)
                : back()->with('error', translate('Transition not allowed from the current state.'));
        }

        return $request->expectsJson()
            ? response()->json(['status' => $thread->refresh()->status])
            : back()->with('success', translate($successMessage));
    }

    /**
     * Phase 9: Template Management — list tenant's WhatsApp templates.
     * Templates are owned by WhatsJet (Meta); GrowthBoost maintains a
     * tenant-scoped local projection and syncs via the IntegrationGateway.
     */
    public function templates(Request $request)
    {
        $tenant = auth_user('web')->tenant;

        $integration = GrowthBoostWhatsappIntegration::where('tenant_id', $tenant->id)
            ->where('connection_status', 'active')
            ->first();

        $templates = [];
        $syncStatus = 'unknown';

        if ($integration) {
            $gateway = app(\App\Services\WhatsJet\IntegrationGateway::class);
            $result = $gateway->getTemplates($tenant);

            if ($result['success']) {
                $templates = $result['data'] ?? [];
                $syncStatus = 'synced';
            } else {
                $syncStatus = 'failed';
            }
        }

        if ($request->expectsJson()) {
            return response()->json([
                'templates' => $templates,
                'sync_status' => $syncStatus,
            ]);
        }

        return view('user.whatsapp.templates', [
            'templates' => $templates,
            'syncStatus' => $syncStatus,
            'integration' => $integration,
            'meta_data' => ['title' => translate('WhatsApp Templates')],
        ]);
    }

    /**
     * Phase 9: Create/submit a WhatsApp template for Meta approval via WhatsJet.
     */
    public function createTemplate(Request $request)
    {
        $tenant = auth_user('web')->tenant;

        $validator = Validator::make($request->all(), [
            'template_name' => 'required|string|max:191',
            'language' => 'required|string|max:10',
            'category' => 'required|string|in:MARKETING,UTILITY,AUTHENTICATION',
            'body_content' => 'required|string',
            'header_content' => 'nullable|string',
            'footer_content' => 'nullable|string',
            'buttons' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return $request->expectsJson()
                ? response()->json(['errors' => $validator->errors()], 422)
                : back()->withErrors($validator);
        }

        $integration = GrowthBoostWhatsappIntegration::where('tenant_id', $tenant->id)
            ->where('connection_status', 'active')
            ->first();

        if (! $integration) {
            return $request->expectsJson()
                ? response()->json(['error' => 'WhatsApp not connected'], 403)
                : back()->with('error', translate('Connect WhatsApp first.'));
        }

        $gateway = app(\App\Services\WhatsJet\IntegrationGateway::class);
        $result = $gateway->createTemplate($tenant, [
            'template_name' => $request->string('template_name'),
            'language' => $request->string('language'),
            'category' => $request->string('category'),
            'body_content' => $request->string('body_content'),
            'header_content' => $request->string('header_content'),
            'footer_content' => $request->string('footer_content'),
            'buttons' => $request->array('buttons'),
        ]);

        if ($result['success']) {
            return $request->expectsJson()
                ? response()->json(['status' => 'submitted', 'data' => $result['data']])
                : back()->with('success', translate('Template submitted for approval.'));
        }

        return $request->expectsJson()
            ? response()->json(['error' => $result['message'] ?? 'Template submission failed'], 422)
            : back()->with('error', translate($result['message'] ?? 'Template submission failed.'));
    }

    /**
     * Phase 9: Synchronize templates from WhatsJet.
     */
    public function syncTemplates(Request $request)
    {
        $tenant = auth_user('web')->tenant;

        $integration = GrowthBoostWhatsappIntegration::where('tenant_id', $tenant->id)
            ->where('connection_status', 'active')
            ->first();

        if (! $integration) {
            return response()->json(['error' => 'WhatsApp not connected'], 403);
        }

        $gateway = app(\App\Services\WhatsJet\IntegrationGateway::class);
        $result = $gateway->getTemplates($tenant);

        if ($result['success']) {
            return response()->json([
                'status' => 'synced',
                'templates' => $result['data'] ?? [],
            ]);
        }

        return response()->json([
            'status' => 'failed',
            'error' => $result['message'] ?? 'Sync failed.',
        ], 422);
    }

    /** Safe projection: NEVER exposes raw secrets (masked only). */
    protected function presentConnection(TenantWhatsappSettings $connection): array    {
        return [
            'id' => $connection->id,
            'phone_id' => $connection->phone_id,
            'waba_id' => $connection->waba_id,
            'business_number' => $connection->business_number,
            'display_name' => $connection->display_name,
            'is_connected' => (bool) $connection->is_connected,
            'verification_status' => $connection->verification_status,
            'webhook_status' => $connection->webhook_status,
            'token_expires_at' => $connection->token_expires_at?->toIso8601String(),
            'api_key_masked' => $this->maskSecret($connection->api_key),
            'access_token_masked' => $this->maskSecret($connection->access_token),
            'has_access_token' => ! empty($connection->access_token),
            'ai_enabled' => (bool) $connection->ai_enabled,
            'handoff_policy' => $connection->handoff_policy,
            'last_inbound_at' => $connection->last_inbound_at?->toIso8601String(),
            'connected_at' => $connection->connected_at?->toIso8601String(),
            'conversation_count' => $connection->conversations()->count(),
        ];
    }

    protected function maskSecret(?string $secret): ?string
    {
        if ($secret === null || $secret === '') {
            return null;
        }

        return '****'.substr($secret, -4);
    }
}