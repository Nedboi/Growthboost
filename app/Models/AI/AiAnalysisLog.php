<?php

namespace App\Models\AI;

use App\Models\Content;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiAnalysisLog extends Model
{
    protected $fillable = [
        'tenant_id',
        'content_id',
        'analysis_type',
        'analysis',
        'confidence',
        'processed_at',
    ];

    protected $casts = [
        'analysis' => 'array',
        'confidence' => 'decimal:4',
        'processed_at' => 'datetime',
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

    public function scopeByType($query, string $analysisType)
    {
        return $query->where('analysis_type', $analysisType);
    }

    public function scopeRecent($query, int $limit = 50)
    {
        return $query->orderBy('processed_at', 'desc')->limit($limit);
    }
}