<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('nazmart_store_links', function (Blueprint $table): void {
            $table->string('nazmart_store_id', 191)->nullable()->index()->after('nazmart_tenant_id');
        });
    }

    public function down(): void
    {
        Schema::table('nazmart_store_links', function (Blueprint $table): void {
            $table->dropIndex(['nazmart_store_id']);
            $table->dropColumn('nazmart_store_id');
        });
    }
};
