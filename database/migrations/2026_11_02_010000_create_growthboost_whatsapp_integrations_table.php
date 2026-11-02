<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * GrowthBoost WhatsApp integrations mapping.
 *
 * Maps a GrowthBoost tenant to a WhatsJet account. This is GrowthBoost's
 * authoritative tenant↔provider mapping — WhatsJet holds the actual
 * WhatsApp credentials; GrowthBoost stores only identifiers + metadata.
 *
 * Constraints:
 *   - One active integration per tenant (unique tenant_id)
 *   - Phone Number ID unique across tenants
 *   - Foreign key to tenants
 *
 * Additive only — no existing tables touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growthboost_whatsapp_integrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete()->unique();
            $table->string('whatsapp_provider', 32)->default('whatjet')->index();
            $table->string('provider_account_id', 64)->nullable()->index();
            $table->string('provider_user_id', 64)->nullable();
            $table->string('provider_whatsapp_account_id', 64)->nullable();
            $table->string('waba_id', 64)->nullable();
            $table->string('phone_number_id', 64)->unique()->nullable()->index();
            $table->string('display_phone_number', 32)->nullable();
            $table->string('business_email', 191)->nullable();
            $table->string('connection_status', 20)->default('pending')->index();
            $table->string('provisioning_status', 40)->default('REQUESTED')->index();
            $table->string('meta_onboarding_status', 40)->nullable();
            $table->boolean('ai_enabled')->default(false);
            $table->string('webhook_sync_status', 20)->default('unknown');
            $table->timestamp('last_synced_at')->nullable();
            // Encrypted at rest — WhatsJet holds the actual credentials
            $table->text('provider_api_key')->nullable();
            $table->text('webhook_secret')->nullable();
            $table->timestamp('last_webhook_received_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'connection_status']);
            $table->index(['tenant_id', 'provisioning_status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growthboost_whatsapp_integrations');
    }
};
