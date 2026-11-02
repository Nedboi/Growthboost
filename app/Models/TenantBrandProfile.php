<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantBrandProfile extends Model
{
    /**
     * The migration creates a singular table name (`tenant_brand_profile`);
     * Eloquent's default pluralization would query a non-existent
     * `tenant_brand_profiles`. Fixed in M4 — the model previously failed
     * every query with "no such table" (latent bug, no callers hit it).
     */
    protected $table = 'tenant_brand_profile';

    protected $fillable = [
        'tenant_id',
        'logo_path',
        'favicon_path',
        'primary_color',
        'secondary_color',
        'accent_color',
        'font_family',
        'brand_name',
        'tagline',
        'about_business',
        'target_audience',
        'preferred_language',
        'regional_expressions',
        'tone',
        'vocabulary',
        'avoid_words',
        'preferred_ctas',
        'approved_product_claims',
        'preferred_content_formats',
        'platform_formatting',
        'business_address',
        'business_phone',
        'business_email',
        'website_url',
    ];

    protected $casts = [
        'platform_formatting' => 'array',
        'vocabulary' => 'array',
        'avoid_words' => 'array',
        'preferred_ctas' => 'array',
        'approved_product_claims' => 'array',
        'preferred_content_formats' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}