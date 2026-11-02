<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantWhatsappContact extends Model
{
    protected $fillable = [
        'tenant_id',
        'name',
        'relationship',
        'phone_number',
        'country_code',
        'role',
        'opt_in',
        'is_verified',
        'last_contacted_at',
        'personalization_notes',
    ];

    protected $casts = [
        'opt_in' => 'boolean',
        'is_verified' => 'boolean',
        'last_contacted_at' => 'datetime',
    ];

    public const ROLES = [
        'primary' => 'Primary Contact',
        'marketing' => 'Marketing Contact',
        'sales' => 'Sales Contact',
        'support' => 'Support Contact',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function getFullNameAttribute(): string
    {
        return "{$this->country_code}{$this->phone_number}";
    }

    public function scopeVerified($query)
    {
        return $query->where('is_verified', true);
    }

    public function scopeOptedIn($query)
    {
        return $query->where('opt_in', true);
    }

    public function scopeByRole($query, string $role)
    {
        return $query->where('role', $role);
    }

    public function markVerified(): void
    {
        $this->update(['is_verified' => true]);
    }

    public function markOptOut(): void
    {
        $this->update(['opt_in' => false]);
    }

    public function markOptIn(): void
    {
        $this->update(['opt_in' => true]);
    }
}