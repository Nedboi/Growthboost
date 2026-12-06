<?php

namespace App\Models;

use App\Traits\EncryptsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TenantWhatsappSettings extends Model
{
    use EncryptsAttributes;

    /**
     * @property int $id
     * @property int $tenant_id
     * @property string $business_number
     * @property string $business_number_country_code
     * @property string $display_name
     * @property string $preferred_language
     * @property string $api_key
     * @property string $phone_id
     * @property string $waba_id
     * @property string $access_token
     * @property string $onboarding_state
     * @property string $registration_state
     * @property string $webhook_subscription_state
     * @property string $messaging_ready_state
     * @property string $verification_status
     * @property string $webhook_status
     * @property string $handoff_policy
     * @property bool $is_connected
     * @property bool $ai_enabled
     * @property bool $allow_ai_notifications
     * @property \Illuminate\Support\Carbon|null $token_expires_at
     * @property \Illuminate\Support\Carbon|null $otp_expires_at
     * @property \Illuminate\Support\Carbon|null $connected_at
     * @property \Illuminate\Support\Carbon|null $last_inbound_at
     * @property \Illuminate\Support\Carbon|null $last_health_check_at
     * @property \Illuminate\Support\Carbon|null $last_webhook_received_at
     * @property \Illuminate\Support\Carbon|null $whatsapp_subscription_expires_at
     * @property \App\Models\Tenant $tenant
     */

    public function __construct(array $attributes = [])
    {
        // Assigning (not redeclaring) keeps the trait property compatible.
        $this->encryptableAttributes = ['api_key', 'access_token'];
        parent::__construct($attributes);
    }

    protected $fillable = [
        'tenant_id',
        'business_number',
        'business_number_country_code',
        'display_name',
        'preferred_language',
        'api_key',
        'phone_id',
        'account_type',
        'phone_number',
        'waba_id',
        'access_token',
        'company_registration_path',
        'token_expires_at',
        'webhook_status',
        'webhook_subscribed_at',
        'whatsapp_message_template',
        'allow_ai_notifications',
        'ai_enabled',
        'ai_capabilities',
        'handoff_policy',
        'is_connected',
        'verification_status',
        'verification_otp',
        'otp_expires_at',
        'verification_attempts',
        'last_sync_at',
        'connected_at',
        'last_inbound_at',
        'onboarding_mode',
        // Embedded Signup v4 onboarding state machine
        'onboarding_state',
        'registration_state',
        'webhook_subscription_state',
        'messaging_ready_state',
        'business_portfolio_id',
        'granted_permissions',
        'last_health_check_at',
        'last_webhook_received_at',
        'last_error_code',
        'last_error_message',
        'disconnected_at',
        'disconnection_reason',
        'onboarding_correlation_id',
        'whatsapp_subscription_expires_at',
        'admin_notes',
    ];

    protected $casts = [
        'allow_ai_notifications' => 'boolean',
        'ai_enabled' => 'boolean',
        'ai_capabilities' => 'array',
        'granted_permissions' => 'array',
        'is_connected' => 'boolean',
        'otp_expires_at' => 'datetime',
        'token_expires_at' => 'datetime',
        'webhook_subscribed_at' => 'datetime',
        'last_sync_at' => 'datetime',
        'connected_at' => 'datetime',
        'last_inbound_at' => 'datetime',
        'last_health_check_at' => 'datetime',
        'last_webhook_received_at' => 'datetime',
        'disconnected_at' => 'datetime',
        'verification_attempts' => 'integer',
        'whatsapp_subscription_expires_at' => 'datetime',
    ];

    public const ACCOUNT_TYPES = [
        'profile' => 'Profile',
        'business' => 'Business',
        'enterprise' => 'Enterprise',
    ];

    public const VERIFICATION_STATUSES = [
        'pending' => 'Pending Verification',
        'verified' => 'Verified',
        'failed' => 'Failed',
    ];

    public const CONNECTION_STATUSES = [
        'connected' => 'Connected',
        'disconnected' => 'Disconnected',
        'pending_verification' => 'Pending Verification',
    ];

    public const HANDOFF_POLICIES = [
        'ai_first' => 'AI first, human on request',
        'human_only' => 'Human only (AI disabled on this number)',
    ];

    /** Embedded Signup v4 onboarding state machine states. */
    public const ONBOARDING_STATES = [
        'not_connected'              => 'Not Connected',
        'onboarding_started'         => 'Onboarding Started',
        'authorization_received'     => 'Authorization Received',
        'validating_assets'          => 'Validating Assets',
        'registration_pending'       => 'Registration Pending',
        'webhook_subscription_pending' => 'Webhook Subscription Pending',
        'health_check_pending'       => 'Health Check Pending',
        'ready'                      => 'Ready',
        'action_required'            => 'Action Required',
        'failed'                     => 'Failed',
        'disconnected'               => 'Disconnected',
    ];

    /** States in which the connection can send/receive messages. */
    public const MESSAGING_READY_STATES = ['ready'];

    /** Terminal or blocking states that prevent messaging. */
    public const MESSAGING_BLOCKED_STATES = [
        'not_connected', 'failed', 'disconnected', 'action_required',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(TenantWhatsappContact::class, 'tenant_id', 'tenant_id');
    }

    /** Conversation threads bound to THIS connected number. */
    public function conversations(): HasMany
    {
        return $this->hasMany(WhatsappConversation::class);
    }

    public function getStatusAttribute(): string
    {
        if (!$this->is_connected) {
            return $this->verification_status === 'pending' ? 'pending_verification' : 'disconnected';
        }
        return 'connected';
    }

    public function getStatusLabelAttribute(): string
    {
        return [
            'connected' => 'Connected',
            'disconnected' => 'Disconnected',
            'pending_verification' => 'Pending Verification',
        ][$this->status];
    }

    public function isVerified(): bool
    {
        return $this->verification_status === 'verified' && $this->is_connected;
    }

    public function canSendMessages(): bool
    {
        return $this->is_verified();
    }

    public function generateOtp(int $length = 6): string
    {
        $otp = rand(pow(10, $length - 1), pow(10, $length) - 1);

        $this->update([
            'verification_otp' => $otp,
            'otp_expires_at' => now()->addMinutes(10),
            'verification_attempts' => 0,
        ]);

        return (string) $otp;
    }

    public function verifyOtp(string $otp): bool
    {
        if (!$this->otp_expires_at || $this->otp_expires_at->isPast()) {
            return false;
        }

        if ($this->verification_otp !== $otp) {
            $this->increment('verification_attempts');
            return false;
        }

        return true;
    }

    public function markVerified(): void
    {
        $this->update([
            'verification_status' => 'verified',
            'is_connected' => true,
            'connected_at' => now(),
            'verification_otp' => null,
            'otp_expires_at' => null,
        ]);
    }

    public function markFailed(): void
    {
        $this->update([
            'verification_status' => 'failed',
            'verification_attempts' => $this->verification_attempts + 1,
        ]);
    }

    public function sendVerificationNotification(): bool
    {
        if (!$this->tenant || !$this->tenant->whatsappSettings?->allow_ai_notifications) {
            return false;
        }

        $otp = $this->generateOtp();
        $message = "Your GrowthBoost verification code is: {$otp}. This code expires in 10 minutes.";

        \App\Jobs\WhatsAppNotificationJob::dispatch($this->tenant, $message);

        return true;
    }

    /** Whether the connection is fully ready to send/receive messages. */
    public function isReady(): bool
    {
        return $this->is_connected
            && $this->verification_status === 'verified'
            && in_array($this->onboarding_state, self::MESSAGING_READY_STATES, true);
    }

    /** Whether messaging is blocked by onboarding state. */
    public function isMessagingBlocked(): bool
    {
        return in_array($this->onboarding_state, self::MESSAGING_BLOCKED_STATES, true)
            || !$this->is_connected;
    }

    /**
     * Transition the onboarding state machine to a new state.
     * Returns false if the target state is not a valid onboarding state.
     */
    public function setOnboardingState(string $state): bool
    {
        if (! array_key_exists($state, self::ONBOARDING_STATES)) {
            return false;
        }

        $this->update(['onboarding_state' => $state]);

        return true;
    }

    /**
     * Record a safe diagnostic error (no secrets) and transition to failed.
     */
    public function recordError(?string $errorCode, ?string $errorMessage): void
    {
        $this->update([
            'onboarding_state' => 'failed',
            'last_error_code' => $errorCode,
            'last_error_message' => $errorMessage,
        ]);
    }

    /**
     * Mark the connection as ready after all onboarding checks pass.
     */
    public function markReady(): void
    {
        $this->update([
            'onboarding_state' => 'ready',
            'is_connected' => true,
            'verification_status' => 'verified',
            'connected_at' => $this->connected_at ?? now(),
            'last_health_check_at' => now(),
            'last_error_code' => null,
            'last_error_message' => null,
        ]);
    }

    /**
     * Mark the connection as disconnected and wipe secrets.
     */
    public function markDisconnected(?string $reason = null): void
    {
        $this->update([
            'onboarding_state' => 'disconnected',
            'is_connected' => false,
            'verification_status' => 'pending',
            'webhook_status' => 'disconnected',
            'access_token' => null,
            'api_key' => null,
            'disconnected_at' => now(),
            'disconnection_reason' => $reason,
        ]);
    }

    /**
     * Record the last webhook received timestamp.
     */
    public function touchLastWebhookReceived(): void
    {
        $this->forceFill(['last_webhook_received_at' => now()])->saveQuietly();
    }

    /**
     * Record a successful health check.
     */
    public function recordHealthCheck(): void
    {
        $this->forceFill(['last_health_check_at' => now()])->saveQuietly();
    }
}