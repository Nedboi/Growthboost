<?php

namespace App\Models\Nazmart;

use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

/**
 * GrowthBoost-side link to a Nazmart store (stancl tenant).
 */
class NazmartStoreLink extends Model
{
    use SoftDeletes;

    public const STATUS_DRAFT = 'draft';

    public const STATUS_PROVISIONING = 'provisioning';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_FAILED = 'failed';

    public const STATUS_PENDING_DOMAIN = 'pending_domain';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = [
        'uid',
        'tenant_id',
        'user_id',
        'nazmart_tenant_id',
        'nazmart_store_id',
        'requested_subdomain',
        'store_name',
        'storefront_url',
        'theme',
        'status',
        'domain_status',
        'idempotency_key',
        'last_sync_at',
        'last_error',
    ];

    protected $casts = [
        'last_sync_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $model): void {
            $model->uid = $model->uid ?? (string) Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function productLinks(): HasMany
    {
        return $this->hasMany(NazmartProductLink::class, 'nazmart_store_link_id');
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE && $this->nazmart_tenant_id !== null;
    }

    /**
     * The Nazmart store identifier used when publishing to Nazmart.
     * Falls back to the Nazmart tenant ID when a distinct store ID was not
     * recorded during provisioning.
     */
    public function effectiveStoreId(): string
    {
        return $this->nazmart_store_id ?? $this->nazmart_tenant_id ?? '';
    }
}
