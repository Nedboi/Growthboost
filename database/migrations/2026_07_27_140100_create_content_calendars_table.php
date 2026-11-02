<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('content_calendars', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('type')->default('blog');
            $table->text('content')->nullable();
            $table->text('excerpt')->nullable();
            $table->timestamp('scheduled_at')->nullable();
            $table->json('keywords')->nullable();
            $table->json('platforms')->nullable();
            $table->string('status')->default('pending');
            $table->string('generated_from')->nullable();
            $table->json('ai_suggestions')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('content_calendars');
    }
};