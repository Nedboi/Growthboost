<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * POD Community engagement + mobile content-plan tables.
 *
 * Extends the existing community_* schema (communities, members, posts,
 * notifications, activities, rules) with the missing first-class social
 * primitives: likes, comments/replies, bookmarks, follows, reports,
 * blocks, member profiles — plus tenant-scoped content plans.
 *
 * All new tables are guarded so pre-existing installs stay untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        // ---- Extra columns on community_posts (native composer support) ----
        Schema::table('community_posts', function (Blueprint $table) {
            if (! Schema::hasColumn('community_posts', 'title')) {
                $table->string('title')->nullable();
            }
            if (! Schema::hasColumn('community_posts', 'category')) {
                $table->string('category', 40)->default('general');
            }
            if (! Schema::hasColumn('community_posts', 'media')) {
                $table->json('media')->nullable();
            }
            if (! Schema::hasColumn('community_posts', 'product_id')) {
                $table->foreignId('product_id')->nullable()
                    ->constrained('products')->nullOnDelete();
            }
            if (! Schema::hasColumn('community_posts', 'likes_count')) {
                $table->unsignedInteger('likes_count')->default(0);
            }
            if (! Schema::hasColumn('community_posts', 'comments_count')) {
                $table->unsignedInteger('comments_count')->default(0);
            }
            if (! Schema::hasColumn('community_posts', 'saves_count')) {
                $table->unsignedInteger('saves_count')->default(0);
            }
            if (! Schema::hasColumn('community_posts', 'edited_at')) {
                $table->timestamp('edited_at')->nullable();
            }
        });

        if (! Schema::hasTable('community_post_likes')) {
            Schema::create('community_post_likes', function (Blueprint $table) {
                $table->id();
                $table->foreignId('community_post_id')->constrained('community_posts')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['community_post_id', 'user_id']);
                $table->index('user_id');
            });
        }
        if (! Schema::hasTable('community_comments')) {
            Schema::create('community_comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('community_post_id')->constrained('community_posts')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('parent_id')->nullable()->constrained('community_comments')->cascadeOnDelete();
                $table->text('content');
                $table->string('status', 20)->default('visible'); // visible|hidden|deleted
                $table->timestamp('edited_at')->nullable();
                $table->timestamps();
                $table->index(['community_post_id', 'status']);
                $table->index(['user_id', 'status']);
            });
        }



        if (! Schema::hasTable('community_post_bookmarks')) {
            Schema::create('community_post_bookmarks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('community_post_id')->constrained('community_posts')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['community_post_id', 'user_id']);
                $table->index('user_id');
            });
        }

        if (! Schema::hasTable('community_follows')) {
            Schema::create('community_follows', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('follower_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('following_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['follower_id', 'following_id']);
                $table->index(['tenant_id', 'following_id']);
            });
        }

        if (! Schema::hasTable('community_reports')) {
            Schema::create('community_reports', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('reporter_id')->constrained('users')->cascadeOnDelete();
                $table->string('reportable_type');
                $table->unsignedBigInteger('reportable_id');
                $table->string('reason', 60);
                $table->text('details')->nullable();
                $table->string('status', 20)->default('pending'); // pending|reviewing|resolved|rejected
                $table->foreignId('handled_by')->nullable()->constrained('users')->nullOnDelete();
                $table->text('resolution')->nullable();
                $table->timestamps();
                $table->index(['reportable_type', 'reportable_id']);
                $table->index(['tenant_id', 'status']);
            });
        }

        if (! Schema::hasTable('community_blocks')) {
            Schema::create('community_blocks', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('blocker_id')->constrained('users')->cascadeOnDelete();
                $table->foreignId('blocked_id')->constrained('users')->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['blocker_id', 'blocked_id']);
                $table->index('blocked_id');
            });
        }

        if (! Schema::hasTable('community_member_profiles')) {
            Schema::create('community_member_profiles', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('headline')->nullable();
                $table->text('bio')->nullable();
                $table->json('niches')->nullable();
                $table->string('location')->nullable();
                $table->string('website')->nullable();
                $table->timestamps();
                $table->unique('user_id');
            });
        }


        // ---- Content plans (Create → Content Plan workflow) ----
        if (! Schema::hasTable('content_plans')) {
            Schema::create('content_plans', function (Blueprint $table) {
                $table->id();
                $table->uuid('uid')->unique();
                $table->foreignId('tenant_id')->constrained('tenants')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('title');
                $table->string('frequency', 20)->default('weekly'); // daily|weekly|custom
                $table->json('platforms')->nullable();
                $table->date('start_date')->nullable();
                $table->string('status', 20)->default('active'); // active|archived
                $table->timestamps();
                $table->index(['tenant_id', 'user_id', 'status']);
            });
        }

        if (! Schema::hasTable('content_plan_items')) {
            Schema::create('content_plan_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('content_plan_id')->constrained('content_plans')->cascadeOnDelete();
                $table->date('scheduled_date');
                $table->string('theme');
                $table->string('platform')->nullable();
                $table->foreignId('content_id')->nullable()->constrained('contents')->nullOnDelete();
                $table->string('status', 20)->default('planned'); // planned|published|skipped
                $table->timestamps();
                $table->index(['content_plan_id', 'scheduled_date']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('content_plan_items');
        Schema::dropIfExists('content_plans');
        Schema::dropIfExists('community_member_profiles');
        Schema::dropIfExists('community_blocks');
        Schema::dropIfExists('community_reports');
        Schema::dropIfExists('community_follows');
        Schema::dropIfExists('community_post_bookmarks');
        Schema::dropIfExists('community_comments');
        Schema::dropIfExists('community_post_likes');
    }
};

