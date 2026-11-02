<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('growth_reports', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('period')->default('monthly');
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->integer('health_score')->default(0);
            $table->json('metrics')->nullable();
            $table->json('recommendations')->nullable();
            $table->json('action_items')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'period', 'generated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('growth_reports');
    }
};