<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class BusinessHealthScore extends Model
{
    use HasFactory;

    protected $fillable = [
        'tenant_id',
        'score',
        'components',
        'grade',
        'calculated_at',
    ];

    protected $casts = [
        'score' => 'decimal:2',
        'components' => 'array',
        'calculated_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function scopeByScore($query, float $minScore)
    {
        return $query->where('score', '>=', $minScore);
    }
}