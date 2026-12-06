<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_whatsapp_settings', function (Blueprint $table) {
            $table->string('account_type', 32)->nullable()->after('phone_id');
            $table->string('phone_number', 32)->nullable()->after('business_number');
            $table->string('company_registration_path', 500)->nullable()->after('phone_number');
        });
    }

    public function down(): void
    {
        Schema::table('tenant_whatsapp_settings', function (Blueprint $table) {
            $table->dropColumn(['account_type', 'phone_number', 'company_registration_path']);
        });
    }
};
