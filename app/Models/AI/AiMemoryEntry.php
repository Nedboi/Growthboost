<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;
use Carbon\Carbon;

class AiMemoryEntry extends Model
{
    use HasFactory;

    protected $table = 'ai_memory_entries';

    protected $fillable = [
        'tenant_id',
        'category',
        'key',
        'value',
        'ttl_days',
        'expires_at',
    ];

    protected $casts = [
        'value' => 'array',
        'ttl_days' => 'integer',
        'expires_at' => 'datetime',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
            
            if ($model->ttl_days && !$model->expires_at) {
                $model->expires_at = Carbon::now()->addDays($model->ttl_days);
            }
        });
    }

    const CATEGORY_BUSINESS_MEMORY = 'business_memory';
    const CATEGORY_PRODUCT_MEMORY = 'product_memory';
    const CATEGORY_CUSTOMER_INSIGHTS = 'customer_insights';
    const CATEGORY_CAMPAIGN_MEMORY = 'campaign_memory';
    const CATEGORY_CONTENT_MEMORY = 'content_memory';
    const CATEGORY_PERFORMANCE_MEMORY = 'performance_memory';

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeByPrefix($query, string $prefix)
    {
        return $query->where('key', 'like', $prefix . '%');
    }

    public function getExpiredAttribute(): bool
    {
        return $this->expires_at && $this->expires_at->isPast();
    }

    public function refreshTtl(): void
    {
        if ($this->ttl_days) {
            $this->update(['expires_at' => Carbon::now()->addDays($this->ttl_days)]);
        }
    }
}