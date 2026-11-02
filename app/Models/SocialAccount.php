<?php

namespace App\Models;

use App\Enums\StatusEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use App\Traits\Filterable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Builder;

class SocialAccount extends Model
{
    use HasFactory , Filterable;

    protected $guarded = [];

    /**
     * Never expose OAuth tokens to the frontend / API responses.
     */
    protected $hidden = [
        'token',
        'refresh_token',
    ];

    protected $casts = [
        'account_information' => 'object',
        'last_synced_at' => 'datetime',
        'access_token_expire_at' => 'datetime',
        'refresh_token_expire_at' => 'datetime',
        // Sensitive credentials are encrypted at rest (Laravel encrypted cast).
        'token' => 'encrypted',
        'refresh_token' => 'encrypted',
    ];

    public function getPlatformSlugAttribute(): string
    {
        return strtolower($this->platform->slug ?? $this->platform->name ?? '');
    }

    const STATUS_CONNECTED = 'connected';
    const STATUS_DISCONNECTED = 'disconnected';

    protected static function booted(){
        static::creating(function (Model $model) {
            $model->uid        = Str::uuid();
        });
    }

    public function admin(): BelongsTo{
        return $this->belongsTo(Admin::class,"admin_id");
    }

    public function user(): BelongsTo{
        return $this->belongsTo(User::class,"user_id");
    }

    public function tenant(): BelongsTo{
        return $this->belongsTo(Tenant::class, 'tenant_id');
    }

    public function platform(): BelongsTo{
        return $this->belongsTo(MediaPlatform::class,"platform_id");
    }

    public function subscription(): BelongsTo{  
        return $this->belongsTo(Subscription::class,"subscription_id");
    }

    public function posts(): HasMany{
        return $this->hasMany(SocialPost::class,"account_id");
    }

    public function socialContents(): HasMany{
        return $this->hasMany(SocialContent::class, 'social_account_id');
    }

    public function scopeActive(Builder $q) :Builder{
        return $q->where('status',StatusEnum::true->status());
    }
    public function scopeInactive(Builder $q) :Builder{
        return $q->where('status',StatusEnum::false->status());
    }


    public function scopeConnected(Builder $q) :Builder{
        return $q->where('is_connected',StatusEnum::true->status());
    }

    public function isExpired(): bool
    {
        if (!$this->access_token_expire_at) {
            return false;
        }
        
        return $this->access_token_expire_at->isPast();
    }

    public function needsRefresh(): bool
    {
        if (!$this->access_token_expire_at) {
            return false;
        }

        // NOTE: operate on copies — subHours() mutates Carbon in place and
        // must never alter the model's live cast attribute.
        $expiresAt = $this->access_token_expire_at->copy();

        return $expiresAt->isFuture() && $expiresAt->copy()->subHours(24)->isPast();
    }
}
