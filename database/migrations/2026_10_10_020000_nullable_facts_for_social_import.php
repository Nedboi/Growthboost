<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Honest unknown facts for social-import drafts/products.
 *
 * AI extraction must leave missing price/stock/currency/brand/SKU as NULL
 * (never invented). Requires schema nullability:
 * - product_drafts.stock / currency -> NULL
 * - product_drafts.video (new, nullable): source video URL for video posts
 * - products.stock / in_stock / currency -> NULL (unknown availability is
 *   stored as NULL, never as a fabricated 0/false/'USD')
 *
 * ALTER ... MODIFY is used instead of change() (no doctrine/dbal).
 * Test/dev/prod environments all run MySQL.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('product_drafts', function ($table) {
            if (! Schema::hasColumn('product_drafts', 'video')) {
                $table->text('video')->nullable()->after('images');
            }
        });

        if (DB::getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE `product_drafts` MODIFY `stock` INT NULL DEFAULT NULL');
            DB::statement('ALTER TABLE `product_drafts` MODIFY `currency` VARCHAR(3) NULL DEFAULT NULL');
            DB::statement('ALTER TABLE `products` MODIFY `stock` INT NULL DEFAULT NULL');
            DB::statement('ALTER TABLE `products` MODIFY `in_stock` TINYINT(1) NULL DEFAULT NULL');
            DB::statement('ALTER TABLE `products` MODIFY `currency` VARCHAR(3) NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('product_drafts', 'video')) {
            Schema::table('product_drafts', function ($table) {
                $table->dropColumn('video');
            });
        }

        if (DB::getDriverName() === 'mysql') {
            DB::statement('UPDATE `product_drafts` SET `stock` = 0 WHERE `stock` IS NULL');
            DB::statement("UPDATE `product_drafts` SET `currency` = 'USD' WHERE `currency` IS NULL");
            DB::statement('UPDATE `products` SET `stock` = 0 WHERE `stock` IS NULL');
            DB::statement('UPDATE `products` SET `in_stock` = 1 WHERE `in_stock` IS NULL');
            DB::statement("UPDATE `products` SET `currency` = 'USD' WHERE `currency` IS NULL");

            DB::statement('ALTER TABLE `product_drafts` MODIFY `stock` INT NOT NULL DEFAULT 0');
            DB::statement("ALTER TABLE `product_drafts` MODIFY `currency` VARCHAR(3) NOT NULL DEFAULT 'USD'");
            DB::statement('ALTER TABLE `products` MODIFY `stock` INT NOT NULL DEFAULT 0');
            DB::statement('ALTER TABLE `products` MODIFY `in_stock` TINYINT(1) NOT NULL DEFAULT 1');
            DB::statement("ALTER TABLE `products` MODIFY `currency` VARCHAR(3) NOT NULL DEFAULT 'USD'");
        }
    }
};
