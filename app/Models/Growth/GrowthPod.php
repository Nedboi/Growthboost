<?php

namespace App\Models\Growth;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class GrowthPod extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'name',
        'slug',
        'description',
        'industry',
        'banner',
        'icon',
        'country',
        'state',
        'city',
        'visibility',
        'member_count',
        'created_by',
    ];

    protected $casts = [
        'visibility' => 'string',
        'member_count' => 'integer',
    ];

    const VISIBILITY_PUBLIC = 'public';
    const VISIBILITY_PRIVATE = 'private';
    const VISIBILITY_HIDDEN = 'hidden';

    protected static function booted(): void
    {
        static::creating(function (Model $model) {
            $model->uid = Str::uuid();
        });
    }

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(\App\Models\Tenant::class);
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }

    public function members(): HasMany
    {
        return $this->hasMany(GrowthPodMember::class, 'pod_id');
    }

    public function posts(): HasMany
    {
        return $this->hasMany(GrowthPost::class, 'pod_id');
    }

    public function scopeByIndustry($query, string $industry)
    {
        return $query->where('industry', $industry);
    }

    public function scopeByLocation($query, ?string $country, ?string $state = null, ?string $city = null)
    {
        $query->where('country', $country);
        if ($state) {
            $query->where('state', $state);
        }
        if ($city) {
            $query->where('city', $city);
        }
        return $query;
    }

    public function scopePublic($query)
    {
        return $query->where('visibility', self::VISIBILITY_PUBLIC);
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    public function isMemberOf(int $userId): bool
    {
        return $this->members()->where('user_id', $userId)->exists();
    }

    public function canJoin(int $userId): bool
    {
        if ($this->visibility === self::VISIBILITY_PRIVATE) {
            return $this->members()->where('user_id', $userId)->exists();
        }
        return true;
    }
}