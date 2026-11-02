<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->json('social_content')->nullable()->after('intelligence');
            $table->timestamp('last_content_update')->nullable()->after('social_content');
            $table->index('last_content_update');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['social_content', 'last_content_update']);
        });
    }
};