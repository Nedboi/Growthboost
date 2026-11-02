<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MerchantPreferences extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'branding_style',
        'tone_of_voice',
        'preferred_platforms',
        'content_frequency',
        'emoji_preference',
        'hashtag_preference',
        'cta_preference',
        'excluded_keywords',
        'preferred_keywords',
        'auto_publish_enabled',
        'auto_publish_delay_hours',
    ];

    protected $casts = [
        'preferred_platforms' => 'array',
        'content_frequency' => 'array',
        'excluded_keywords' => 'array',
        'preferred_keywords' => 'array',
        'auto_publish_enabled' => 'boolean',
        'auto_publish_delay_hours' => 'integer',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected static function booted(): void
    {
        static::creating(function (self $model) {
            $model->uid = \Str::uuid();
        });
    }
}