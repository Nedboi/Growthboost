<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * WhatsApp conversation THREAD (tenant + connection + customer phone).
 *
 * Holds the AI/human control state machine required by the WhatsApp SaaS
 * master plan. Message history stays in sales_conversations (flat log);
 * this entity only owns state, identity and bounded-context metadata.
 */
class WhatsappConversation extends Model
{
    public const STATUS_AI_ACTIVE = 'AI_ACTIVE';

    public const STATUS_HUMAN_REQUESTED = 'HUMAN_REQUESTED';

    public const STATUS_HUMAN_ACTIVE = 'HUMAN_ACTIVE';

    public const STATUS_AI_RESUMED = 'AI_RESUMED';

    public const STATUS_CHECKOUT_PENDING = 'CHECKOUT_PENDING';

    public const STATUS_ORDER_COMPLETED = 'ORDER_COMPLETED';

    public const STATUS_CLOSED = 'CLOSED';

    public const STATUSES = [
        self::STATUS_AI_ACTIVE,
        self::STATUS_HUMAN_REQUESTED,
        self::STATUS_HUMAN_ACTIVE,
        self::STATUS_AI_RESUMED,
        self::STATUS_CHECKOUT_PENDING,
        self::STATUS_ORDER_COMPLETED,
        self::STATUS_CLOSED,
    ];

    /** States in which the AI must NOT send customer-facing replies. */
    public const HUMAN_CONTROLLED_STATUSES = [
        self::STATUS_HUMAN_REQUESTED,
        self::STATUS_HUMAN_ACTIVE,
        self::STATUS_CLOSED,
    ];

    protected $table = 'whatsapp_conversations';

    protected $fillable = [
        'tenant_id',
        'tenant_whatsapp_settings_id',
        'external_customer_phone',
        'external_thread_id',
        'profile_name',
        'status',
        'summary',
        'summary_generated_at',
        'last_message_at',
        'last_inbound_at',
        'last_outbound_at',
        'last_inbound_message_id',
        'human_user_id',
        'human_requested_at',
        'human_taken_over_at',
        'ai_resumed_at',
        'closed_at',
        'metadata',
    ];

    protected $casts = [
        'summary_generated_at' => 'datetime',
        'last_message_at' => 'datetime',
        'last_inbound_at' => 'datetime',
        'last_outbound_at' => 'datetime',
        'human_requested_at' => 'datetime',
        'human_taken_over_at' => 'datetime',
        'ai_resumed_at' => 'datetime',
        'closed_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function connection(): BelongsTo
    {
        return $this->belongsTo(TenantWhatsappSettings::class, 'tenant_whatsapp_settings_id');
    }

    /**
     * Bounded conversation history for this thread's customer.
     *
     * sales_conversations has no phone column (it lives in metadata JSON),
     * so the phone filter runs in PHP for driver portability — the same
     * pattern already used by HandlesWhatsAppTools::getWhatsAppMessages().
     * Newest N rows are fetched, then filtered and reversed to
     * chronological order. Never unbounded.
     *
     * @return array<int, array{direction:string, message:string, created_at:?string}>
     */
    public function recentMessages(int $limit = 20): array
    {
        $limit = max(1, min(50, $limit));
        $phone = $this->external_customer_phone;

        $rows = \Illuminate\Support\Facades\DB::table('sales_conversations')
            ->where('tenant_id', $this->tenant_id)
            ->where('channel', 'whatsapp')
            ->orderByDesc('created_at')
            ->limit($limit * 5)
            ->get();

        $filtered = $rows->filter(function ($m) use ($phone) {
            $meta = is_string($m->metadata ?? null)
                ? (json_decode($m->metadata, true) ?: [])
                : (array) ($m->metadata ?? []);

            $metaPhone = WhatsappConversation::normalizePhone((string) ($meta['phone'] ?? ''));

            return $metaPhone !== '' && $metaPhone === $phone;
        })->take($limit);

        return $filtered
            ->map(fn ($m) => [
                'direction' => (string) ((is_string($m->metadata ?? null)
                    ? (json_decode($m->metadata, true) ?: [])
                    : (array) ($m->metadata ?? []))['direction'] ?? 'outbound'),
                'message' => (string) $m->message,
                'created_at' => $m->created_at ?? null,
            ])
            ->reverse()
            ->values()
            ->all();
    }

    public function scopeForTenant($query, int $tenantId)
    {
        return $query->where('tenant_id', $tenantId);
    }

    /** True when the AI is allowed to send customer-facing replies. */
    public function aiCanReply(): bool
    {
        return ! in_array($this->status, self::HUMAN_CONTROLLED_STATUSES, true);
    }

    public function isHumanControlled(): bool
    {
        return in_array($this->status, [self::STATUS_HUMAN_REQUESTED, self::STATUS_HUMAN_ACTIVE], true);
    }

    /** Normalize a WhatsApp sender id to digits only (stable thread key). */
    public static function normalizePhone(string $phone): string
    {
        return preg_replace('/[^0-9]/', '', $phone) ?? '';
    }
}
