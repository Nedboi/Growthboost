<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tenant_whatsapp_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('relationship')->nullable();
            $table->string('phone_number');
            $table->string('country_code', 5)->default('+1');
            $table->string('role')->default('primary');
            $table->boolean('opt_in')->default(true);
            $table->boolean('is_verified')->default(false);
            $table->timestamp('last_contacted_at')->nullable();
            $table->text('personalization_notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'role']);
            $table->unique(['tenant_id', 'phone_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_whatsapp_contacts');
    }
};