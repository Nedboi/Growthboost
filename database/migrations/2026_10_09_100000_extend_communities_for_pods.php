<?php use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('communities', function (Blueprint $table) {
            if (!Schema::hasColumn('communities', 'status')) {
                $table->string('status', 20)->default('active')->after('requires_approval')->index();
            }
            if (!Schema::hasColumn('communities', 'visibility')) {
                $table->string('visibility', 20)->default('public')->after('status');
            }
            if (!Schema::hasColumn('communities', 'join_policy')) {
                $table->string('join_policy', 20)->default('open')->after('visibility');
            }
            if (!Schema::hasColumn('communities', 'member_limit')) {
                $table->unsignedInteger('member_limit')->nullable()->after('join_policy');
            }
            if (!Schema::hasColumn('communities', 'image')) {
                $table->string('image')->nullable()->after('logo');
            }
        });
        Schema::table('community_members', function (Blueprint $table) {
            if (!Schema::hasColumn('community_members', 'approved_by')) {
                $table->unsignedBigInteger('approved_by')->nullable()->after('approved_at');
            }
            if (!Schema::hasColumn('community_members', 'invitation_token')) {
                $table->string('invitation_token', 64)->nullable()->unique()->after('approved_by');
            }
        });
        Schema::table('community_posts', function (Blueprint $table) {
            if (!Schema::hasColumn('community_posts', 'social_account_id')) {
                $table->unsignedBigInteger('social_account_id')->nullable()->after('social_post_id');
            }
            if (!Schema::hasColumn('community_posts', 'platform')) {
                $table->string('platform', 30)->nullable()->after('social_account_id')->index();
            }
            if (!Schema::hasColumn('community_posts', 'external_post_id')) {
                $table->string('external_post_id')->nullable()->after('platform');
            }
            if (!Schema::hasColumn('community_posts', 'permalink')) {
                $table->text('permalink')->nullable()->after('external_post_id');
            }
            if (!Schema::hasColumn('community_posts', 'preview_text')) {
                $table->text('preview_text')->nullable()->after('content');
            }
            if (!Schema::hasColumn('community_posts', 'preview_media')) {
                $table->json('preview_media')->nullable()->after('preview_text');
            }
            if (!Schema::hasColumn('community_posts', 'published_at')) {
                $table->timestamp('published_at')->nullable()->after('shared_at');
            }
            if (!Schema::hasColumn('community_posts', 'feed_status')) {
                $table->string('feed_status', 20)->default('visible')->after('status')->index();
            }
        });
        Schema::table('community_notifications', function (Blueprint $table) {
            if (!Schema::hasColumn('community_notifications', 'actor_id')) {
                $table->unsignedBigInteger('actor_id')->nullable()->after('user_id');
            }
            if (!Schema::hasColumn('community_notifications', 'feed_item_id')) {
                $table->unsignedBigInteger('feed_item_id')->nullable()->after('community_id');
            }
            if (!Schema::hasColumn('community_notifications', 'delivery')) {
                $table->string('delivery', 20)->default('queued')->after('is_read');
            }
        });
    }
    public function down(): void
    {
        foreach (['delivery','feed_item_id','actor_id'] as $c) {
            if (Schema::hasColumn('community_notifications', $c)) {
                Schema::table('community_notifications', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
        foreach (['feed_status','published_at','preview_media','preview_text','permalink','external_post_id','platform','social_account_id'] as $c) {
            if (Schema::hasColumn('community_posts', $c)) {
                Schema::table('community_posts', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
        foreach (['invitation_token','approved_by'] as $c) {
            if (Schema::hasColumn('community_members', $c)) {
                Schema::table('community_members', function (Blueprint $t) use ($c) {
                    try { $t->dropUnique(['community_members_'.$c.'_unique']); } catch (\Throwable $e) {}
                    $t->dropColumn($c);
                });
            }
        }
        foreach (['image','member_limit','join_policy','visibility','status'] as $c) {
            if (Schema::hasColumn('communities', $c)) {
                Schema::table('communities', fn (Blueprint $t) => $t->dropColumn($c));
            }
        }
    }
};
