<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiUsage extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'feature_type',
        'model_used',
        'tokens_used',
        'cost',
        'input_type',
        'input_data',
        'output_data',
    ];

    protected $casts = [
        'cost' => 'decimal:6',
        'tokens_used' => 'integer',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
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

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeFeatureType($query, string $type)
    {
        return $query->where('feature_type', $type);
    }

    public function scopeThisMonth($query)
    {
        return $query->whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year);
    }

    public static function getTotalTokensThisMonth(int $tenantId): int
    {
        return static::forTenant($tenantId)
            ->thisMonth()
            ->sum('tokens_used');
    }
}
