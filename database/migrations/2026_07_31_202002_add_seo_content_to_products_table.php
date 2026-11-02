<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('seo_content')->nullable()->after('social_content');
            $table->timestamp('last_seo_update')->nullable()->after('seo_content');
            $table->index('last_seo_update');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['seo_content', 'last_seo_update']);
        });
    }
};