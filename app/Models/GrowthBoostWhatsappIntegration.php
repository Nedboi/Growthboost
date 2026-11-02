<?php

namespace App\Models;

use App\Traits\EncryptsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * GrowthBoostWhatsappIntegration
 *
 * Maps a GrowthBoost tenant to a WhatsJet account. GrowthBoost's
 * authoritative tenant↔provider mapping for WhatsApp.
 *
 * Credentials (provider_api_key, webhook_secret) are encrypted at rest
 * via EncryptsAttributes and are never exposed in API responses.
 *
 * @property int $id
 * @property int $tenant_id
 * @property string $whatsapp_provider
 * @property string $provider_account_id
 * @property string $provider_user_id
 * @property string $provider_whatsapp_account_id
 * @property string $waba_id
 * @property string $phone_number_id
 * @property string $display_phone_number
 * @property string $business_email
 * @property string $connection_status
 * @property string $provisioning_status
 * @property string $meta_onboarding_status
 * @property bool $ai_enabled
 * @property string $webhook_sync_status
 * @property \Illuminate\Support\Carbon|null $last_synced_at
 * @property string $provider_api_key (encrypted)
 * @property string $webhook_secret (encrypted)
 * @property \Illuminate\Support\Carbon|null $last_webhook_received_at
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property Tenant $tenant
 */
class GrowthBoostWhatsappIntegration extends Model
{
    use EncryptsAttributes;

    protected $table = 'growthboost_whatsapp_integrations';

    public function __construct(array $attributes = [])
    {
        $this->encryptableAttributes = ['provider_api_key', 'webhook_secret'];
        parent::__construct($attributes);
    }

    protected $fillable = [
        'tenant_id',
        'whatsapp_provider',
        'provider_account_id',
        'provider_user_id',
        'provider_whatsapp_account_id',
        'waba_id',
        'phone_number_id',
        'display_phone_number',
        'business_email',
        'connection_status',
        'provisioning_status',
        'meta_onboarding_status',
        'ai_enabled',
        'webhook_sync_status',
        'last_synced_at',
        'provider_api_key',
        'webhook_secret',
        'last_webhook_received_at',
    ];

    protected $casts = [
        'ai_enabled' => 'boolean',
        'last_synced_at' => 'datetime',
        'last_webhook_received_at' => 'datetime',
    ];

    public const CONNECTION_STATUSES = [
        'pending' => 'Pending',
        'active' => 'Active',
        'suspended' => 'Suspended',
        'disconnected' => 'Disconnected',
        'failed' => 'Failed',
    ];

    public const PROVISIONING_STATUSES = [
        'REQUESTED' => 'Requested',
        'SUBSCRIPTION_PENDING' => 'Subscription Pending',
        'AWAITING_META_AUTHORIZATION' => 'Awaiting Meta Authorization',
        'META_AUTHORIZED' => 'Meta Authorized',
        'PROVISIONING' => 'Provisioning',
        'ACTIVE' => 'Active',
        'FAILED' => 'Failed',
        'SUSPENDED' => 'Suspended',
        'DISCONNECTED' => 'Disconnected',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Whether the integration can send/receive messages.
     */
    public function isActive(): bool
    {
        return $this->connection_status === 'active';
    }

    /**
     * Whether messaging is blocked.
     */
    public function isMessagingBlocked(): bool
    {
        return ! in_array($this->connection_status, ['active'], true);
    }

    /**
     * Safe projection — never exposes encrypted credentials.
     */
    public function present(): array
    {
        return [
            'id' => $this->id,
            'tenant_id' => $this->tenant_id,
            'whatsapp_provider' => $this->whatsapp_provider,
            'provider_account_id' => $this->provider_account_id,
            'provider_user_id' => $this->provider_user_id,
            'provider_whatsapp_account_id' => $this->provider_whatsapp_account_id,
            'waba_id' => $this->waba_id,
            'phone_number_id' => $this->phone_number_id,
            'display_phone_number' => $this->display_phone_number,
            'business_email' => $this->business_email,
            'connection_status' => $this->connection_status,
            'provisioning_status' => $this->provisioning_status,
            'meta_onboarding_status' => $this->meta_onboarding_status,
            'ai_enabled' => (bool) $this->ai_enabled,
            'webhook_sync_status' => $this->webhook_sync_status,
            'last_synced_at' => $this->last_synced_at?->toIso8601String(),
            'last_webhook_received_at' => $this->last_webhook_received_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'has_api_key' => ! blank($this->provider_api_key),
            'has_webhook_secret' => ! blank($this->webhook_secret),
            'is_active' => $this->isActive(),
        ];
    }
}
