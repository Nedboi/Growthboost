<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp webhook DELIVERY CLAIMS (Phase 4 / WhatsApp SaaS).
 *
 * Race-safe replay/duplicate protection: Meta may deliver the same
 * webhook more than once (and hostile parties may replay it). A unique
 * insert on (phone_id, external_message_id) claims the delivery before
 * any processing — the donor-A Redis SET NX / ProcessedWebhook pattern
 * rebuilt as a driver-independent DB constraint.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('phone_id', 64);
            $table->string('external_message_id', 191);
            $table->unsignedBigInteger('tenant_id')->nullable()->index();
            $table->string('direction', 10)->default('inbound');
            $table->string('event_type', 32)->default('message');
            $table->char('payload_hash', 64);
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->unique(['phone_id', 'external_message_id'], 'wa_webhook_claim_unique');
            $table->index(['tenant_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_webhook_events');
    }
};
