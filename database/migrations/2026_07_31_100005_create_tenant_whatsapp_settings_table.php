<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_whatsapp_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('business_number')->nullable();
            $table->string('business_number_country_code', 5)->default('+1');
            $table->string('display_name')->nullable();
            $table->string('preferred_language')->default('en');
            $table->string('api_key')->nullable();
            $table->string('phone_id')->nullable();
            $table->text('whatsapp_message_template')->nullable();
            $table->boolean('allow_ai_notifications')->default(true);
            $table->boolean('is_connected')->default(false);
            $table->enum('verification_status', ['pending', 'verified', 'failed'])->default('pending');
            $table->string('verification_otp')->nullable();
            $table->timestamp('otp_expires_at')->nullable();
            $table->unsignedInteger('verification_attempts')->default(0);
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamp('connected_at')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
            $table->index('verification_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_whatsapp_settings');
    }
};