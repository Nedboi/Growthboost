<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class DigitalAsset extends Model
{
    protected $fillable = [
        'tenant_id',
        'title',
        'description',
        'file_path',
        'original_filename',
        'file_type',
        'mime_type',
        'file_size',
        'dimensions',
        'colors',
        'tags',
        'ai_tags',
        'detected_objects',
        'faces',
        'ocr_text',
        'extracted_metadata',
        'embeddings',
        'category',
        'industry',
        'campaign',
        'audience',
        'product_association',
        'brand_association',
        'upload_source',
        'status',
        'ai_confidence',
        'virality_potential',
        'engagement_score',
        'analyzed_at',
    ];

    protected $casts = [
        'colors' => 'array',
        'tags' => 'array',
        'ai_tags' => 'array',
        'detected_objects' => 'array',
        'faces' => 'array',
        'ocr_text' => 'array',
        'extracted_metadata' => 'array',
        'embeddings' => 'array',
        'ai_confidence' => 'decimal:4',
        'virality_potential' => 'decimal:2',
        'engagement_score' => 'decimal:2',
        'analyzed_at' => 'datetime',
        'file_size' => 'integer',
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

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByCategory($query, string $category)
    {
        return $query->where('category', $category);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeAnalyzed($query)
    {
        return $query->whereNotNull('analyzed_at');
    }

    public function markAsAnalyzed(array $analysis): void
    {
        $this->status = 'analyzed';
        $this->analyzed_at = now();
        $this->ai_confidence = $analysis['confidence'] ?? 0;
        $this->virality_potential = $analysis['virality_potential'] ?? 0;
        $this->engagement_score = $analysis['engagement_score'] ?? 0;
        $this->tags = array_merge($this->tags ?? [], $analysis['tags'] ?? []);
        $this->ai_tags = $analysis['ai_tags'] ?? [];
        $this->save();
    }

    public function updateMetadata(array $metadata): void
    {
        $this->extracted_metadata = array_merge($this->extracted_metadata ?? [], $metadata);
        $this->save();
    }
}