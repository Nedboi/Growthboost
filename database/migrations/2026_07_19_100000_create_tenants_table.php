<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenants', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->string('company_name');
            $table->string('subdomain')->unique()->nullable();
            $table->string('domain')->nullable();
            $table->string('logo_path')->nullable();
            $table->string('primary_color', 7)->default('#7f56d9');
            $table->string('secondary_color', 7)->default('#ffbf00');
            $table->string('timezone')->default('UTC');
            $table->string('locale')->default('en');
            $table->json('settings')->nullable();
            $table->timestamp('trial_ends_at')->nullable();
            $table->timestamp('subscription_ends_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenants');
    }
};
