<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extend tenant_whatsapp_settings for the official Meta WhatsApp Cloud
 * API connection lifecycle (Phase 2 / WhatsApp SaaS).
 *
 * Additive + defaulted only — existing rows keep working untouched:
 * ai_enabled=true preserves current behaviour, handoff_policy=ai_first
 * matches today's unconditional-AI behaviour, everything else NULL.
 * Also adds the missing phone_id index used by webhook resolution.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_whatsapp_settings', function (Blueprint $table) {
            $table->string('waba_id', 64)->nullable()->after('phone_id');
            $table->text('access_token')->nullable()->after('waba_id');
            $table->timestamp('token_expires_at')->nullable()->after('access_token');
            $table->string('webhook_status', 20)->default('unknown')->after('token_expires_at');
            $table->timestamp('webhook_subscribed_at')->nullable()->after('webhook_status');
            $table->boolean('ai_enabled')->default(true)->after('allow_ai_notifications');
            $table->json('ai_capabilities')->nullable()->after('ai_enabled');
            $table->string('handoff_policy', 20)->default('ai_first')->after('ai_capabilities');
            $table->timestamp('last_inbound_at')->nullable()->after('connected_at');
            $table->string('onboarding_mode', 20)->default('manual')->after('last_inbound_at');

            $table->index('phone_id');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_whatsapp_settings', function (Blueprint $table) {
            $table->dropIndex(['phone_id']);
            $table->dropColumn([
                'waba_id',
                'access_token',
                'token_expires_at',
                'webhook_status',
                'webhook_subscribed_at',
                'ai_enabled',
                'ai_capabilities',
                'handoff_policy',
                'last_inbound_at',
                'onboarding_mode',
            ]);
        });
    }
};
