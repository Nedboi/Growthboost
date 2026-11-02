<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extend tenant_whatsapp_settings for Meta WhatsApp Embedded Signup v4.
 *
 * Additive + defaulted only — existing rows keep working untouched.
 * All new columns are nullable with sensible defaults so existing
 * manual-connection rows continue to function.
 *
 * Columns added:
 *   onboarding_state        — explicit onboarding FSM state
 *   registration_state      — Meta phone-number registration status
 *   webhook_subscription_state — WABA webhook subscription status
 *   messaging_ready_state   — whether the number can send/receive
 *   business_portfolio_id   — Meta Business Portfolio ID (when available)
 *   granted_permissions     — OAuth/scopes granted during onboarding
 *   last_health_check_at    — last successful Meta API health check
 *   last_webhook_received_at — last inbound webhook timestamp
 *   last_error_code         — safe diagnostic code (no secrets)
 *   last_error_message      — safe diagnostic message (no secrets)
 *   disconnected_at         — when the connection was disabled
 *   disconnection_reason    — why it was disconnected
 *   onboarding_correlation_id — idempotency key for onboarding retries
 *
 * Indexes:
 *   phone_id (already exists from prior migration) — webhook resolution
 *   onboarding_correlation_id — idempotent onboarding lookup
 *   onboarding_state — admin/ops queries for stuck onboarding
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_whatsapp_settings', function (Blueprint $table) {
            $table->string('onboarding_state', 40)
                ->default('not_connected')
                ->after('onboarding_mode');

            $table->string('registration_state', 40)
                ->nullable()
                ->after('onboarding_state');

            $table->string('webhook_subscription_state', 40)
                ->nullable()
                ->after('registration_state');

            $table->string('messaging_ready_state', 40)
                ->nullable()
                ->after('webhook_subscription_state');

            $table->string('business_portfolio_id', 64)
                ->nullable()
                ->after('messaging_ready_state');

            $table->json('granted_permissions')
                ->nullable()
                ->after('business_portfolio_id');

            $table->timestamp('last_health_check_at')
                ->nullable()
                ->after('granted_permissions');

            $table->timestamp('last_webhook_received_at')
                ->nullable()
                ->after('last_health_check_at');

            $table->string('last_error_code', 64)
                ->nullable()
                ->after('last_webhook_received_at');

            $table->text('last_error_message')
                ->nullable()
                ->after('last_error_code');

            $table->timestamp('disconnected_at')
                ->nullable()
                ->after('last_error_message');

            $table->text('disconnection_reason')
                ->nullable()
                ->after('disconnected_at');

            $table->string('onboarding_correlation_id', 64)
                ->nullable()
                ->after('disconnection_reason');

            $table->index('onboarding_correlation_id');
            $table->index('onboarding_state');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_whatsapp_settings', function (Blueprint $table) {
            $table->dropIndex(['onboarding_correlation_id']);
            $table->dropIndex(['onboarding_state']);
            $table->dropColumn([
                'onboarding_state',
                'registration_state',
                'webhook_subscription_state',
                'messaging_ready_state',
                'business_portfolio_id',
                'granted_permissions',
                'last_health_check_at',
                'last_webhook_received_at',
                'last_error_code',
                'last_error_message',
                'disconnected_at',
                'disconnection_reason',
                'onboarding_correlation_id',
            ]);
        });
    }
};
