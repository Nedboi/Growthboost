<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * WhatsApp message template registry (tenant-scoped).
 *
 * Mirrors a Meta-approved template so tenants can select and send it
 * without calling Meta on every render. Sensitive template data is
 * metadata only — no access tokens stored here.
 */
class WhatsappMessageTemplate extends Model
{
    protected $table = 'whatsapp_message_templates';

    protected $fillable = [
        'tenant_id',
        'tenant_whatsapp_settings_id',
        'template_name',
        'language',
        'category',
        'approval_status',
        'template_metadata',
        'synced_at',
    ];

    protected $casts = [
        'template_metadata' => 'array',
        'synced_at' => 'datetime',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(TenantWhatsappSettings::class, 'tenant_whatsapp_settings_id');
    }
}
