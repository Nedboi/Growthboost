<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The publishing codebase (PublisherService, PublishingJob, PostManager and
     * the POD permalink resolver) already writes these attributes to
     * social_posts, but the columns were never created. Every successful
     * content-pipeline publish therefore failed with "Unknown column"
     * (external_url on update, title/excerpt/hashtags/tags on insert).
     */
    public function up(): void
    {
        Schema::table('social_posts', function (Blueprint $table) {
            if (!Schema::hasColumn('social_posts', 'external_url')) {
                $table->text('external_url')->nullable()->after('link');
            }
            if (!Schema::hasColumn('social_posts', 'title')) {
                $table->string('title')->nullable()->after('content');
            }
            if (!Schema::hasColumn('social_posts', 'excerpt')) {
                $table->text('excerpt')->nullable()->after('title');
            }
            if (!Schema::hasColumn('social_posts', 'hashtags')) {
                $table->json('hashtags')->nullable()->after('excerpt');
            }
            if (!Schema::hasColumn('social_posts', 'tags')) {
                $table->json('tags')->nullable()->after('hashtags');
            }
            if (!Schema::hasColumn('social_posts', 'error_message')) {
                $table->text('error_message')->nullable()->after('platform_response');
            }
        });
    }

    public function down(): void
    {
        foreach (['error_message', 'tags', 'hashtags', 'excerpt', 'title', 'external_url'] as $column) {
            if (Schema::hasColumn('social_posts', $column)) {
                Schema::table('social_posts', fn (Blueprint $t) => $t->dropColumn($column));
            }
        }
    }
};
