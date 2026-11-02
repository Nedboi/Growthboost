<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Widen connected_websites WhatsApp secret columns to TEXT so the
 * enc2: encryption-at-rest trait (EncryptsAttributes) can never overflow
 * the previous VARCHAR(255) limits.
 *
 * Raw MySQL DDL: doctrine/dbal is NOT a dependency in this project, so
 * Blueprint::change() is unavailable. Purely widening — existing
 * plaintext values stay valid (the trait returns non-prefixed values
 * as legacy plaintext).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return; // widening only applies to the MySQL deployment
        }

        DB::statement('ALTER TABLE connected_websites MODIFY whatsapp_api_key TEXT NULL');
        DB::statement('ALTER TABLE connected_websites MODIFY whatsapp_access_token TEXT NULL');
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() !== 'mysql') {
            return;
        }

        DB::statement('ALTER TABLE connected_websites MODIFY whatsapp_api_key VARCHAR(255) NULL');
        DB::statement('ALTER TABLE connected_websites MODIFY whatsapp_access_token VARCHAR(255) NULL');
    }
};
