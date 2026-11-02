<?php

namespace App\Models;

use App\Traits\EncryptsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConnectedWebsite extends Model
{
    use EncryptsAttributes;

    public function __construct(array $attributes = [])
    {
        // Assigning (not redeclaring) keeps the trait property compatible.
        $this->encryptableAttributes = ['whatsapp_api_key', 'whatsapp_access_token'];
        parent::__construct($attributes);
    }

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = $model->uid ?? \Illuminate\Support\Str::uuid();
        });
    }

    protected $fillable = [
        'uid',
        'tenant_id',
        'name',
        'connector_type',
        'website_url',
        'api_credentials',
        'settings',
        'status',
        'last_sync_at',
        'last_error_at',
        'last_error_message',
        'whatsapp_api_key',
        'whatsapp_phone_number',
        'whatsapp_access_token',
        'whatsapp_business_account_id',
    ];

    protected $casts = [
        'api_credentials' => 'array',
        'settings' => 'array',
        'last_sync_at' => 'datetime',
        'last_error_at' => 'datetime',
        'status' => 'string',
    ];

    const STATUS_PENDING = 'pending';
    const STATUS_CONNECTED = 'connected';
    const STATUS_ERROR = 'error';
    const STATUS_DISCONNECTED = 'disconnected';

    public function scopePending($query)
    {
        return $query->where('status', self::STATUS_PENDING);
    }

    public function scopeConnected($query)
    {
        return $query->where('status', self::STATUS_CONNECTED);
    }

    public function scopeWithError($query)
    {
        return $query->where('status', self::STATUS_ERROR);
    }

    public function isConnected(): bool
    {
        return $this->status === self::STATUS_CONNECTED;
    }

    public function hasError(): bool
    {
        return $this->status === self::STATUS_ERROR;
    }

    public function markAsConnected(): void
    {
        $this->update(['status' => self::STATUS_CONNECTED]);
    }

    public function markAsError(string $errorMessage, ?\DateTime $errorAt = null): void
    {
        $this->update([
            'status' => self::STATUS_ERROR,
            'last_error_message' => $errorMessage,
            'last_error_at' => $errorAt ?? now(),
        ]);
    }

    public function markAsDisconnected(): void
    {
        $this->update(['status' => self::STATUS_DISCONNECTED]);
    }

    public function hasWhatsAppEnabled(): bool
    {
        return !empty($this->whatsapp_api_key) 
            && !empty($this->whatsapp_phone_number);
    }

    public function getWhatsAppConfig(): array
    {
        return [
            'api_key' => $this->whatsapp_api_key,
            'phone_number' => $this->whatsapp_phone_number,
            'access_token' => $this->whatsapp_access_token,
            'business_account_id' => $this->whatsapp_business_account_id,
        ];
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
