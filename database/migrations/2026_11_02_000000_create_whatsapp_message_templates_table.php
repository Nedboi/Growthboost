<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WhatsApp message TEMPLATES (Stage 1).
 *
 * Tenant-scoped registry of Meta-approved message templates that can be
 * sent via sendTemplate(). Stores the template name + language so the
 * tenant can select from their own approved templates without Meta API
 * calls on every render.
 *
 * Additive only — no existing tables touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_message_templates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tenant_whatsapp_settings_id')
                ->constrained('tenant_whatsapp_settings')
                ->cascadeOnDelete();
            $table->string('template_name', 191);
            $table->string('language', 10)->default('en');
            $table->string('category', 32)->nullable(); // MARKETING, UTILITY, AUTHENTICATION
            $table->string('approval_status', 32)->nullable(); // APPROVED, PENDING, REJECTED
            $table->json('template_metadata')->nullable(); // components, sample, etc.
            $table->timestamp('synced_at')->nullable(); // last Meta sync
            $table->timestamps();

            $table->unique(
                ['tenant_id', 'tenant_whatsapp_settings_id', 'template_name', 'language'],
                'wa_template_tenant_conn_name_lang_unique'
            );
            $table->index(['tenant_id', 'approval_status']);
            $table->index(['tenant_whatsapp_settings_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_message_templates');
    }
};
