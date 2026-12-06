<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nazmart_store_links', function (Blueprint $table) {
            $table->string('phone', 64)->nullable()->after('store_name');
            $table->string('business_category', 64)->nullable()->after('phone');
            $table->string('callback_url', 500)->nullable()->after('business_category');
        });
    }

    public function down(): void
    {
        Schema::table('nazmart_store_links', function (Blueprint $table) {
            $table->dropColumn(['phone', 'business_category', 'callback_url']);
        });
    }
};
