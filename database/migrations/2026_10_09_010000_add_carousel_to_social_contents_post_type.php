<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Instagram inbound sync support: `carousel` post type.
 *
 * social_contents.post_type is an ENUM without 'carousel', but the
 * Instagram Graph API returns CAROUSEL_ALBUM and the provider normalizes
 * it to 'carousel'. Extend the enum in a DB-aware way (MySQL + SQLite).
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = Schema::getConnection()->getDriverName();

        if ($driver === 'mysql') {
            DB::statement(
                "ALTER TABLE social_contents MODIFY post_type ENUM('feed','video','image','story','reel','carousel') NULL"
            );

            return;
        }

        // SQLite (tests): recreate via doctrine/dbal if present, else no-op
        // since SQLite does not enforce ENUM values.
    }

    public function down(): void
    {
        if (Schema::getConnection()->getDriverName() === 'mysql') {
            DB::statement(
                "ALTER TABLE social_contents MODIFY post_type ENUM('feed','video','image','story','reel') NULL"
            );
        }
    }
};
