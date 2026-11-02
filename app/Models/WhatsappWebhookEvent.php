<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;

/**
 * One row per SEEN webhook delivery (replay/duplicate claim).
 *
 * Unique on (phone_id, external_message_id): the first request inserts;
 * every redelivery/replay hits the constraint and is rejected before any
 * processing happens. tenant_id may be NULL when the phone number is
 * unknown — such replays are still claimed so they cannot be re-processed.
 */
class WhatsappWebhookEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'whatsapp_webhook_events';

    protected $fillable = [
        'phone_id',
        'external_message_id',
        'tenant_id',
        'direction',
        'event_type',
        'payload_hash',
        'processed_at',
        'created_at',
    ];

    protected $casts = [
        'processed_at' => 'datetime',
        'created_at' => 'datetime',
    ];

    /**
     * Atomically claim a webhook delivery.
     *
     * @return bool true when this is the FIRST delivery (claim acquired);
     *              false when it is a duplicate/replay
     */
    public static function claim(
        string $phoneId,
        string $externalMessageId,
        ?int $tenantId,
        string $rawPayload,
        string $eventType = 'message'
    ): bool {
        if ($phoneId === '' || $externalMessageId === '') {
            return false;
        }

        try {
            static::create([
                'phone_id' => mb_substr($phoneId, 0, 64),
                'external_message_id' => mb_substr($externalMessageId, 0, 191),
                'tenant_id' => $tenantId,
                'direction' => 'inbound',
                'event_type' => $eventType,
                'payload_hash' => hash('sha256', $rawPayload),
                'processed_at' => now(),
                'created_at' => now(),
            ]);

            return true;
        } catch (QueryException $e) {
            // 23000 = duplicate entry (MySQL) — already claimed.
            if ((string) $e->getCode() === '23000') {
                return false;
            }

            throw $e;
        }
    }
}
