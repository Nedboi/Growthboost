<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_success_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('log_type');
            $table->text('message');
            $table->json('data')->nullable();
            $table->string('severity')->default('info');
            $table->timestamps();

            $table->index(['tenant_id', 'log_type', 'severity']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_success_logs');
    }
};