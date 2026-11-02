<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('growth_post_likes', function (Blueprint $table) {
            $table->string('platform')->nullable()->after('user_id');
            $table->string('platform_post_id')->nullable()->after('platform');
            $table->string('platform_user_id')->nullable()->after('platform_post_id');
            $table->timestamp('liked_at')->nullable()->after('platform_user_id');
        });

        Schema::table('growth_post_comments', function (Blueprint $table) {
            $table->string('platform')->nullable()->after('user_id');
            $table->string('platform_comment_id')->nullable()->after('platform');
            $table->string('author_name')->nullable()->after('platform_comment_id');
            $table->string('author_avatar')->nullable()->after('author_name');
        });

        Schema::table('growth_post_shares', function (Blueprint $table) {
            $table->string('platform_share_id')->nullable()->after('user_id');
            $table->json('shared_to')->nullable()->after('platform');
            $table->text('share_message')->nullable()->after('shared_to');
            $table->timestamp('shared_at')->nullable()->after('share_message');
        });
    }

    public function down(): void
    {
        Schema::table('growth_post_shares', function (Blueprint $table) {
            $table->dropColumn([
                'platform_share_id',
                'shared_to',
                'share_message',
                'shared_at',
            ]);
        });

        Schema::table('growth_post_comments', function (Blueprint $table) {
            $table->dropColumn([
                'platform',
                'platform_comment_id',
                'author_name',
                'author_avatar',
            ]);
        });

        Schema::table('growth_post_likes', function (Blueprint $table) {
            $table->dropColumn([
                'platform',
                'platform_post_id',
                'platform_user_id',
                'liked_at',
            ]);
        });
    }
};