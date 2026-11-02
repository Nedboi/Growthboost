<?php

namespace App\Models\Analytics;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ContentCalendar extends Model
{
    protected $fillable = [
        'tenant_id',
        'title',
        'type',
        'content',
        'excerpt',
        'scheduled_at',
        'keywords',
        'platforms',
        'status',
        'generated_from',
        'ai_suggestions',
    ];

    protected $casts = [
        'keywords' => 'array',
        'platforms' => 'array',
        'ai_suggestions' => 'array',
        'scheduled_at' => 'datetime',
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
        return $this->belongsTo(\App\Models\Tenant::class);
    }

    public function scopeForTenant($query, $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeScheduled($query)
    {
        return $query->where('status', 'scheduled')
            ->where('scheduled_at', '>', now());
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function isReadyToPublish(): bool
    {
        return $this->status === 'scheduled' && $this->scheduled_at->isPast();
    }
}