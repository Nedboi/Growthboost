<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CommunityMemberProfile extends Model
{
    protected $fillable = [
        'tenant_id',
        'user_id',
        'headline',
        'bio',
        'niches',
        'location',
        'website',
    ];

    protected $casts = [
        'niches' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
