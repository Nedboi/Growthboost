<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessLocation extends Model
{
    protected $fillable = [
        'tenant_id',
        'business_profile_id',
        'country',
        'state',
        'city',
        'latitude',
        'longitude',
        'delivery_radius',
        'delivery_available',
        'physical_store',
        'address_line1',
        'address_line2',
        'postal_code',
    ];

    protected $casts = [
        'latitude' => 'decimal:8',
        'longitude' => 'decimal:8',
        'delivery_radius' => 'decimal:2',
        'delivery_available' => 'boolean',
        'physical_store' => 'boolean',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function businessProfile(): BelongsTo
    {
        return $this->belongsTo(BusinessProfile::class);
    }
}