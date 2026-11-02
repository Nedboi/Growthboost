<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links a product draft to the commerce product created from it, so the
 * draft lifecycle (draft -> review -> approved) can reference its result.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_drafts', function (Blueprint $table) {
            if (!Schema::hasColumn('product_drafts', 'product_id')) {
                $table->unsignedBigInteger('product_id')->nullable()->index()->after('external_id');
                $table->foreign('product_id')->references('id')->on('products')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('product_drafts', function (Blueprint $table) {
            if (Schema::hasColumn('product_drafts', 'product_id')) {
                $table->dropForeign(['product_id']);
                $table->dropColumn('product_id');
            }
        });
    }
};