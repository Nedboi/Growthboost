<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_job_executions', function (Blueprint $table) {
            $table->id();
            $table->string('job_id')->unique();
            $table->string('job_class');
            $table->unsignedBigInteger('tenant_id')->nullable();
            $table->unsignedBigInteger('event_id')->nullable();
            $table->json('payload')->nullable();
            $table->string('status')->default('pending');
            $table->unsignedInteger('attempt')->default(1);
            $table->text('error_message')->nullable();
            $table->string('queue')->default('default');
            $table->timestamp('available_at')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['job_class', 'status']);
            $table->index(['queue', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_job_executions');
    }
};