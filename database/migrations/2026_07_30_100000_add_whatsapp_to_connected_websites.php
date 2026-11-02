<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connected_websites', function (Blueprint $table) {
            $table->string('whatsapp_api_key')->nullable()->after('status');
            $table->string('whatsapp_phone_number')->nullable()->after('whatsapp_api_key');
            $table->string('whatsapp_access_token')->nullable()->after('whatsapp_phone_number');
            $table->string('whatsapp_business_account_id')->nullable()->after('whatsapp_access_token');
            
            $table->index('whatsapp_api_key');
            $table->index('whatsapp_phone_number');
        });
    }

    public function down(): void
    {
        Schema::table('connected_websites', function (Blueprint $table) {
            $table->dropColumn([
                'whatsapp_api_key',
                'whatsapp_phone_number',
                'whatsapp_access_token',
                'whatsapp_business_account_id',
            ]);
        });
    }
};