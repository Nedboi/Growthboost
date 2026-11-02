<?php

namespace App\Models\AI;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class AiMemoryBank extends Model
{
    protected $fillable = [
        'tenant_id',
        'data',
        'profile',
        'preferences',
        'campaign_history',
        'performance_insights',
        'best_practices',
        'last_accessed_at',
    ];

    protected $casts = [
        'data' => 'array',
        'profile' => 'array',
        'preferences' => 'array',
        'campaign_history' => 'array',
        'performance_insights' => 'array',
        'best_practices' => 'array',
        'last_accessed_at' => 'datetime',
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

    public function updateProfile(array $profile): void
    {
        $this->profile = array_merge($this->profile ?? [], $profile);
        $this->save();
    }

    public function updatePreferences(array $preferences): void
    {
        $this->preferences = array_merge($this->preferences ?? [], $preferences);
        $this->save();
    }

    public function addCampaignHistory(array $history): void
    {
        $history = $this->campaign_history ?? [];
        $history[] = $history;
        $this->campaign_history = $history;
        $this->save();
    }

    public function addPerformanceInsight(array $insight): void
    {
        $insights = $this->performance_insights ?? [];
        $insights[] = $insight;
        $this->performance_insights = $insights;
        $this->save();
    }

    public function get(string $key, $default = null)
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, $value): void
    {
        $data = $this->data ?? [];
        $data[$key] = $value;
        $this->data = $data;
        $this->save();
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }
}