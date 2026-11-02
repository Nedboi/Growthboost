<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiKnowledgeVault extends Model
{
    protected $fillable = [
        'tenant_id',
        'title',
        'description',
        'file_type',
        'file_path',
        'original_filename',
        'metadata',
        'extracted_text',
        'embeddings',
        'chunk_count',
        'is_indexed',
        'indexed_at',
        'processed_at',
    ];

    protected $casts = [
        'metadata' => 'array',
        'extracted_text' => 'array',
        'embeddings' => 'array',
        'chunk_count' => 'integer',
        'is_indexed' => 'boolean',
        'indexed_at' => 'datetime',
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

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeIndexed($query)
    {
        return $query->where('is_indexed', true);
    }

    public function scopeByFileType($query, string $fileType)
    {
        return $query->where('file_type', $fileType);
    }

    public function markAsIndexed(): void
    {
        $this->is_indexed = true;
        $this->indexed_at = now();
        $this->save();
    }

    public function addEmbedding(array $embedding): void
    {
        $embeddings = $this->embeddings ?? [];
        $embeddings[] = $embedding;
        $this->embeddings = $embeddings;
        $this->save();
    }

    public function addExtractedText(string $text): void
    {
        $texts = $this->extracted_text ?? [];
        $texts[] = $text;
        $this->extracted_text = $texts;
        $this->save();
    }
}