<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usage_limits', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('resource_type'); // ai_tokens, posts, storage, social_accounts, websites
            $table->integer('limit_value')->default(0); // 0 = unlimited
            $table->integer('used_value')->default(0);
            $table->string('period')->default('monthly'); // monthly, yearly, lifetime
            $table->timestamp('period_starts_at')->nullable();
            $table->timestamp('period_ends_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'resource_type']);
            $table->index('period_ends_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usage_limits');
    }
};
