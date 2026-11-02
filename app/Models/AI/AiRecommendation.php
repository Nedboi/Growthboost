<?php

namespace App\Models\AI;

use App\Models\Content;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiRecommendation extends Model
{
    protected $fillable = [
        'tenant_id',
        'content_id',
        'type',
        'title',
        'description',
        'priority',
        'status',
        'confidence',
        'metadata',
        'applied_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'confidence' => 'decimal:4',
        'applied_at' => 'datetime',
        'priority' => 'integer',
    ];

    protected static function booted()
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function content(): BelongsTo
    {
        return $this->belongsTo(Content::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeByPriority($query, string $direction = 'desc')
    {
        return $query->orderBy('priority', $direction);
    }

    public function apply(): void
    {
        $this->status = 'applied';
        $this->applied_at = now();
        $this->save();
    }

    public function dismiss(): void
    {
        $this->status = 'dismissed';
        $this->save();
    }
}