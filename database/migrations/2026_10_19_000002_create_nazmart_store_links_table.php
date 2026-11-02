<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nazmart_store_links', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->index()->nullable();
            $table->unsignedBigInteger('tenant_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('nazmart_tenant_id', 191)->nullable()->index();
            $table->string('requested_subdomain', 64)->nullable();
            $table->string('store_name', 191);
            $table->string('storefront_url', 500)->nullable();
            $table->string('theme', 64)->nullable();
            $table->string('status', 32)->default('draft')->index(); // draft|provisioning|active|failed|pending_domain|suspended
            $table->string('domain_status', 32)->nullable();
            $table->string('idempotency_key', 191)->unique();
            $table->timestamp('last_sync_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique(['tenant_id', 'nazmart_tenant_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nazmart_store_links');
    }
};
