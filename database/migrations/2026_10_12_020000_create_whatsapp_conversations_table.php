<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp conversation THREADS (Phase 5 / WhatsApp SaaS).
 *
 * sales_conversations stays the per-message log; this table is the
 * multi-turn thread with the AI/human control state machine required by
 * the master plan (AI_ACTIVE … CLOSED). Scoped by tenant AND connection,
 * so two tenants can hold threads for the same customer phone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_whatsapp_settings_id')->constrained('tenant_whatsapp_settings')->cascadeOnDelete();
            $table->string('external_customer_phone', 32);
            $table->string('external_thread_id', 191)->nullable();
            $table->string('profile_name', 191)->nullable();
            $table->string('status', 20)->default('AI_ACTIVE');
            $table->text('summary')->nullable();
            $table->timestamp('summary_generated_at')->nullable();
            $table->timestamp('last_message_at')->nullable();
            $table->timestamp('last_inbound_at')->nullable();
            $table->timestamp('last_outbound_at')->nullable();
            $table->string('last_inbound_message_id', 191)->nullable();
            $table->unsignedBigInteger('human_user_id')->nullable()->index();
            $table->timestamp('human_requested_at')->nullable();
            $table->timestamp('human_taken_over_at')->nullable();
            $table->timestamp('ai_resumed_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'tenant_whatsapp_settings_id', 'external_customer_phone'],
                'wa_conv_tenant_conn_phone_unique'
            );
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'last_message_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_conversations');
    }
};
