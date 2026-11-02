<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds SEO optimization + merchant review fields to product_drafts:
 *  - SEO title / meta description / image alt text (derived from the
 *    merchant's own social content — never invented from scratch)
 *  - AI explanation shown to the merchant ("GrowthBoost found this product
 *    in your Instagram post...")
 *  - Media provenance so the review screen can ask for an upload when the
 *    platform only offers temporary/limited media URLs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_drafts', function (Blueprint $table) {
            if (!Schema::hasColumn('product_drafts', 'seo_title')) {
                $table->string('seo_title')->nullable()->after('hashtags');
            }
            if (!Schema::hasColumn('product_drafts', 'seo_description')) {
                $table->text('seo_description')->nullable()->after('seo_title');
            }
            if (!Schema::hasColumn('product_drafts', 'alt_text')) {
                $table->string('alt_text')->nullable()->after('seo_description');
            }
            if (!Schema::hasColumn('product_drafts', 'ai_explanation')) {
                $table->text('ai_explanation')->nullable()->after('alt_text');
            }
            if (!Schema::hasColumn('product_drafts', 'media_source')) {
                // reference | imported | needs_upload
                $table->string('media_source', 20)->default('reference')->after('ai_explanation');
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_drafts', function (Blueprint $table) {
            foreach (['media_source', 'ai_explanation', 'alt_text', 'seo_description', 'seo_title'] as $column) {
                if (Schema::hasColumn('product_drafts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};