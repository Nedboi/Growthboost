<?php

use App\Enums\StatusEnum;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('social_contents', function (Blueprint $table) {
            $table->id();
            $table->string('uid', 100)->index()->nullable();
            $table->unsignedBigInteger('tenant_id')->index()->constrained('tenants')->cascadeOnDelete();
            $table->unsignedBigInteger('social_account_id')->nullable()->index()->constrained('social_accounts')->cascadeOnDelete();
            
            $table->string('platform', 50);
            $table->string('platform_post_id', 191);
            
            $table->enum('post_type', ['feed', 'video', 'image', 'story', 'reel'])->nullable();
            $table->text('caption')->nullable();
            $table->text('description')->nullable();
            
            $table->string('media_url')->nullable();
            $table->string('thumbnail_url')->nullable();
            
            $table->string('permalink')->nullable();
            $table->timestamp('published_at')->nullable();
            
            $table->json('metadata')->nullable();
            $table->text('platform_response')->nullable();
            
            $table->enum('sync_status', ['pending', 'synced', 'failed', 'converted'])
                  ->default('pending')
                  ->index();
            
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->foreign('product_id')->references('id')->on('products')->onDelete('set null');
            
            $table->timestamps();
            
            $table->unique(['tenant_id', 'platform', 'platform_post_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('social_contents');
    }
};