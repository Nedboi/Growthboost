<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class BusinessRecommendation extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'type',
        'title',
        'description',
        'data',
        'priority',
        'channel',
        'scheduled_at',
        'delivered_at',
        'accepted',
    ];

    protected $casts = [
        'data' => 'array',
        'scheduled_at' => 'datetime',
        'delivered_at' => 'datetime',
        'accepted' => 'boolean',
    ];

    public const PRIORITY_HIGH = 'high';
    public const PRIORITY_MEDIUM = 'medium';
    public const PRIORITY_LOW = 'low';

    public const CHANNEL_WHASTAPP = 'whatsapp';
    public const CHANNEL_DASHBOARD = 'dashboard';
    public const CHANNEL_EMAIL = 'email';
    public const CHANNEL_PUSH = 'push';

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeByType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopePending($query)
    {
        return $query->where('delivered_at', null);
    }

    public function scopeByPriority($query, string $priority)
    {
        return $query->where('priority', $priority);
    }
}