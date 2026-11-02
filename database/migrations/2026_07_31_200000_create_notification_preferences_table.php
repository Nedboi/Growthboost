<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->boolean('marketing_alerts')->default(true);
            $table->boolean('sales_alerts')->default(true);
            $table->boolean('inventory_alerts')->default(true);
            $table->boolean('seo_alerts')->default(true);
            $table->boolean('recommendation_alerts')->default(true);
            $table->boolean('campaign_alerts')->default(true);
            $table->boolean('daily_summary')->default(false);
            $table->boolean('weekly_report')->default(false);
            $table->boolean('emergency_alerts')->default(true);
            $table->string('notification_channel', 20)->default('whatsapp');
            $table->json('custom_alerts')->nullable();
            $table->timestamps();

            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_preferences');
    }
};