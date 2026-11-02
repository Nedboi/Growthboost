<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->string('title');
            $table->json('data');
            $table->string('period_start');
            $table->string('period_end');
            $table->timestamp('generated_at')->useCurrent();
            $table->string('file_path')->nullable();
            $table->boolean('is_readable')->default(true);
            $table->timestamps();

            $table->index(['tenant_id', 'type', 'period_start']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_reports');
    }
};