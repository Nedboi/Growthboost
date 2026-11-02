<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seo_audits', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->integer('overall_score')->default(0);
            $table->json('issues')->nullable();
            $table->json('recommendations')->nullable();
            $table->json('strengths')->nullable();
            $table->json('metrics')->nullable();
            $table->timestamp('audited_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'audited_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seo_audits');
    }
};