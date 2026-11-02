<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nazmart_identity_links', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->index()->nullable();
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedBigInteger('nazmart_user_id')->nullable()->index();
            $table->string('status', 32)->default('pending')->index(); // pending|provisioning|linked|failed
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->text('last_error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nazmart_identity_links');
    }
};
