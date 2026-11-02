<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Close the last open dedupe gap from the POD audit: the same social post
     * can only appear once per POD. Without a unique index, two concurrent
     * event deliveries (retry + duplicate dispatch) can both pass the
     * firstOrCreate pre-check and insert duplicate feed rows.
     */
    public function up(): void
    {
        // Remove pre-existing duplicates, keeping the oldest row per (pod, post).
        // Portable across MySQL and SQLite (the test database).
        DB::statement(
            "DELETE FROM community_posts
             WHERE social_post_id IS NOT NULL
               AND id NOT IN (
                   SELECT MIN(id) FROM community_posts
                   WHERE social_post_id IS NOT NULL
                   GROUP BY community_id, social_post_id
               )"
        );


        $indexes = $this->existingIndexNames('community_posts');
        if (!in_array('community_posts_pod_post_unique', $indexes, true)) {
            Schema::table('community_posts', function (Blueprint $table) {
                $table->unique(['community_id', 'social_post_id'], 'community_posts_pod_post_unique');
            });
        }
    }

    public function down(): void
    {
        $indexes = $this->existingIndexNames('community_posts');
        if (in_array('community_posts_pod_post_unique', $indexes, true)) {
            Schema::table('community_posts', function (Blueprint $table) {
                $table->dropUnique('community_posts_pod_post_unique');
            });
        }
    }

    /**
     * Return index/key names for a table in a database-agnostic way.
     * MySQL uses SHOW INDEX FROM; SQLite uses PRAGMA index_list.
     */
    protected function existingIndexNames(string $table): array
    {
        $connection = Schema::getConnection();
        $driver = $connection->getDriverName();

        if ($driver === 'sqlite') {
            $rows = $connection->select(sprintf("PRAGMA index_list('%s')", $table));
            return array_column($rows ?? [], 'name');
        }

        return array_column($connection->select(sprintf("SHOW INDEX FROM %s", $table)), 'Key_name');
    }

};


