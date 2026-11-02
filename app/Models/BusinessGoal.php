<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BusinessGoal extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'business_profile_id',
        'title',
        'description',
        'priority',
        'is_custom',
    ];

    protected $casts = [
        'priority' => 'integer',
        'is_custom' => 'boolean',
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
