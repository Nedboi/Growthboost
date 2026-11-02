<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * AI Workforce tables:
 *
 *  - social_contents.extracted_frames : video frame extraction candidates
 *  - ai_worker_settings               : per-tenant worker modes/limits (human control)
 *  - ai_customer_profiles             : Customer 360 (facts / preferences / predictions)
 *  - ai_proactive_messages            : governance ledger for AI-initiated messages
 *  - referrals                        : referral tracking + attribution + rewards
 */
return new class extends Migration
{
    public function up(): void
    {
        // Video frame extraction candidates on social posts.
        Schema::table('social_contents', function (Blueprint $table) {
            if (!Schema::hasColumn('social_contents', 'extracted_frames')) {
                $table->json('extracted_frames')->nullable()->after('local_media_path');
            }
        });

        // Per-tenant worker control: AUTO | APPROVAL_REQUIRED | HUMAN_ONLY | DISABLED.
        Schema::create('ai_worker_settings', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('worker_type')->index();
            $table->string('mode', 30)->default('auto'); // auto|approval_required|human_only|disabled
            $table->json('limits')->nullable();          // frequency caps, cooldowns, quiet hours
            $table->json('message_style')->nullable();   // tone overrides per tenant
            $table->timestamp('paused_until')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'worker_type']);
        });

        // Customer 360 per tenant. Facts vs stated preferences vs inferences vs predictions.
        Schema::create('ai_customer_profiles', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->json('facts')->nullable();          // observed: orders, spend, favourite products...
            $table->json('preferences')->nullable();    // size/colour/style/meal with confidence scores
            $table->json('predictions')->nullable();    // reorder interval, next likely purchase, churn risk
            $table->decimal('lifetime_value', 12, 2)->default(0);
            $table->integer('order_count')->default(0);
            $table->integer('avg_order_interval_days')->nullable();
            $table->timestamp('last_order_at')->nullable();
            $table->string('tier', 20)->default('standard'); // standard|vip
            $table->boolean('marketing_opt_in')->default(true);
            $table->timestamp('last_contacted_at')->nullable();
            $table->timestamp('last_engaged_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'user_id']);
            $table->index(['tenant_id', 'tier']);
            $table->index(['tenant_id', 'last_order_at']);
        });

        // Governance ledger: every AI-initiated customer contact attempt
        // (sent OR suppressed with reason) for auditability and dedupe.
        Schema::create('ai_proactive_messages', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('worker_type');
            $table->string('trigger_event');
            $table->string('channel', 20)->default('whatsapp');
            $table->text('message')->nullable();
            $table->string('state', 20)->default('suppressed'); // sent|suppressed|failed|approved_pending
            $table->string('suppress_reason')->nullable();
            $table->json('context')->nullable();
            $table->string('idempotency_key')->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'idempotency_key']);
            $table->index(['tenant_id', 'state']);
            $table->index(['tenant_id', 'user_id', 'created_at']);
        });

        // Referral program tracking.
        Schema::create('referrals', function (Blueprint $table) {
            $table->id();
            $table->uuid('uid')->unique();
            $table->foreignId('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignId('referrer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('referred_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('referral_code', 32)->unique();
            $table->string('referral_link')->nullable();
            $table->unsignedInteger('clicks')->default(0);
            $table->string('status', 20)->default('invited'); // invited|clicked|joined|converted|rewarded
            $table->decimal('revenue_attributed', 12, 2)->default(0);
            $table->json('reward')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->timestamp('rewarded_at')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'referrer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('referrals');
        Schema::dropIfExists('ai_proactive_messages');
        Schema::dropIfExists('ai_customer_profiles');
        Schema::dropIfExists('ai_worker_settings');

        Schema::table('social_contents', function (Blueprint $table) {
            if (Schema::hasColumn('social_contents', 'extracted_frames')) {
                $table->dropColumn('extracted_frames');
            }
        });
    }
};