<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('digital_assets', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('file_path');
            $table->string('original_filename');
            $table->string('file_type');
            $table->string('mime_type');
            $table->unsignedBigInteger('file_size')->default(0);
            $table->string('dimensions')->nullable();
            $table->json('colors')->nullable();
            $table->json('tags')->nullable();
            $table->json('ai_tags')->nullable();
            $table->json('detected_objects')->nullable();
            $table->json('faces')->nullable();
            $table->json('ocr_text')->nullable();
            $table->json('extracted_metadata')->nullable();
            $table->json('embeddings')->nullable();
            $table->string('category')->nullable();
            $table->string('industry')->nullable();
            $table->string('campaign')->nullable();
            $table->string('audience')->nullable();
            $table->string('product_association')->nullable();
            $table->string('brand_association')->nullable();
            $table->string('upload_source')->nullable();
            $table->string('status')->default('uploaded');
            $table->decimal('ai_confidence', 5, 4)->default(0.00);
            $table->decimal('virality_potential', 5, 2)->default(0);
            $table->decimal('engagement_score', 5, 2)->default(0);
            $table->timestamp('analyzed_at')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['tenant_id', 'category']);
            $table->index(['tenant_id', 'file_type']);
            $table->index('status');
            $table->index('campaign');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('digital_assets');
    }
};