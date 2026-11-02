<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('connected_websites', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('connector_type'); // woocommerce, wordpress, shopify, rest_api, nazmart, vendora, hexacom
            $table->string('website_url');
            $table->json('api_credentials')->nullable(); // encrypted credentials
            $table->json('settings')->nullable(); // additional settings
            $table->enum('status', ['pending', 'connected', 'error', 'disconnected'])->default('pending');
            $table->timestamp('last_sync_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->text('last_error_message')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'connector_type']);
            $table->index('status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('connected_websites');
    }
};
