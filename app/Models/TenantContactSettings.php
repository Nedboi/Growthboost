<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TenantContactSettings extends Model
{
    protected $fillable = [
        'tenant_id',
        'contact_email',
        'contact_phone',
        'contact_name',
        'contact_position',
        'contact_message',
        'support_email',
        'support_phone',
        'sales_email',
        'sales_phone',
    ];

    protected $casts = [
        'contact_message' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}