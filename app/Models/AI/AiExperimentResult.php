<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Support\Str;

class AiExperimentResult extends Model
{
    use HasFactory, SoftDeletes;

    protected $table = 'ai_experiment_results';

    protected $fillable = [
        'tenant_id',
        'experiment_name',
        'variant',
        'impressions',
        'clicks',
        'conversions',
        'revenue',
        'ctr',
        'conversion_rate',
    ];

    protected $casts = [
        'impressions' => 'integer',
        'clicks' => 'integer',
        'conversions' => 'integer',
        'revenue' => 'decimal:12:2',
        'ctr' => 'decimal:8:4',
        'conversion_rate' => 'decimal:8:4',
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

    public function scopeByExperiment($query, string $experimentName)
    {
        return $query->where('experiment_name', $experimentName);
    }

    public function calculateCtr(): float
    {
        if ($this->impressions == 0) {
            return 0;
        }
        return ($this->clicks / $this->impressions) * 100;
    }

    public function calculateConversionRate(): float
    {
        if ($this->clicks == 0) {
            return 0;
        }
        return ($this->conversions / $this->clicks) * 100;
    }

    public function calculateRevenuePerClick(): float
    {
        if ($this->clicks == 0) {
            return 0;
        }
        return $this->revenue / $this->clicks;
    }
}