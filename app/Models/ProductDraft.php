<?php

namespace App\Models;

use App\Enums\StatusEnum;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class ProductDraft extends Model
{
    use HasFactory;

    protected $fillable = [
        'uid',
        'tenant_id',
        'social_content_id',
        'name',
        'slug',
        'description',
        'short_description',
        'category',
        'subcategory',
        'brand',
        'price',
        'regular_price',
        'sale_price',
        'currency',
        'sku',
        'stock',
        'images',
        'video',
        'variants',
        'tags',
        'attributes',
        'sizes',
        'colors',
        'keywords',
        'hashtags',
        'seo_title',
        'seo_description',
        'alt_text',
        'ai_explanation',
        'media_source',
        'confidence_scores',
        'extraction_source',
        'status',
        'product_type',
        'external_id',
    ];

    protected $casts = [
        'price' => 'decimal:2',
        'regular_price' => 'decimal:2',
        'sale_price' => 'decimal:2',
        'stock' => 'integer',
        'images' => 'array',
        'variants' => 'array',
        'tags' => 'array',
        'attributes' => 'array',
        'sizes' => 'array',
        'colors' => 'array',
        'keywords' => 'array',
        'hashtags' => 'array',
        'confidence_scores' => 'array',
        'status' => 'string',
    ];

    const STATUS_DRAFT = 'draft';
    const STATUS_REVIEW = 'review';
    const STATUS_APPROVED = 'approved';
    const STATUS_REJECTED = 'rejected';

    // Media provenance modes (platform compliance)
    public const MEDIA_REFERENCE = 'reference';
    public const MEDIA_IMPORTED = 'imported';
    public const MEDIA_NEEDS_UPLOAD = 'needs_upload';

    // Confidence thresholds used by the review UI
    public const CONFIDENCE_HIGH = 80;
    public const CONFIDENCE_MEDIUM = 60;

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

    public function socialContent(): BelongsTo
    {
        return $this->belongsTo(SocialContent::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function scopeByStatus($query, string $status)
    {
        return $query->where('status', $status);
    }

    public function scopeAwaitingReview($query)
    {
        return $query->whereIn('status', [self::STATUS_DRAFT, self::STATUS_REVIEW]);
    }

    public function getConfidenceLevelAttribute(): int
    {
        if (empty($this->confidence_scores)) {
            return 0;
        }
        
        $validScores = array_filter($this->confidence_scores, fn($score) => $score > 0);
        if (empty($validScores)) {
            return 0;
        }
        
        return (int) (array_sum($validScores) / count($validScores));
    }

    public function getMissingFieldsAttribute(): array
    {
        $missing = [];
        
        if (empty($this->name)) $missing[] = 'name';
        if (empty($this->description)) $missing[] = 'description';
        if (empty($this->price)) $missing[] = 'price';
        // Currency is a fact, not a default: an unpublished draft ships no
        // currency, so publish stays blocked until the merchant confirms it.
        if (empty($this->currency)) $missing[] = 'currency';
        if (empty($this->category)) $missing[] = 'category';
        
        return $missing;
    }

    /**
     * Field-level review state for the merchant review screen:
     * detected (high confidence) | inferred (medium/low) | missing.
     * Every "missing" field renders as "Needs confirmation".
     */
    public function getFieldStatesAttribute(): array
    {
        $scores = $this->confidence_scores ?? [];
        $fields = ['name', 'description', 'price', 'currency', 'category', 'brand', 'sku', 'stock', 'variants'];

        $states = [];
        foreach ($fields as $field) {
            $score = (int) ($scores[$field] ?? 0);
            $value = $this->{$field};

            $isEmpty = $field === 'variants'
                ? empty($value)
                : (is_array($value) ? empty($value) : ((string) ($value ?? '') === '') && $value !== 0 && $value !== '0');

            if ($isEmpty && $score <= 0) {
                $states[$field] = ['state' => 'missing', 'confidence' => 0];
            } elseif ($score >= self::CONFIDENCE_HIGH && !$isEmpty) {
                $states[$field] = ['state' => 'detected', 'confidence' => $score];
            } else {
                $states[$field] = ['state' => 'inferred', 'confidence' => $score > 0 ? $score : 50];
            }
        }

        return $states;
    }

    public function hasLowConfidenceFields(): bool
    {
        foreach ($this->field_states as $state) {
            if ($state['state'] !== 'detected') {
                return true;
            }
        }

        return false;
    }

    public function isComplete(): bool
    {
        // Required-field gate: a merchant-approved draft must have the
        // essential values present. Confidence scores are AI metadata and
        // must NOT block a manually completed draft from publishing.
        return empty($this->missing_fields);
    }
}