<?php

namespace Database\Seeders;

use App\Models\Growth\GrowthPod;
use App\Models\Growth\GrowthPodMember;
use App\Models\Growth\JointCampaign;
use App\Models\Growth\JointCampaignMember;
use App\Models\Growth\MerchantMatch;
use App\Models\Growth\MerchantProfile;
use App\Models\Growth\TrustScore;
use App\Models\Growth\GrowthExchangeRequest;
use App\Models\Growth\CampaignPayment;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class GrowthNetworkSeeder extends Seeder
{
    public function run(): void
    {
        $this->command->info('Seeding Growth Network data...');

        $tenants = Tenant::all();
        $users = User::all();
        
        if ($tenants->isEmpty()) {
            $this->command->error('No tenants found. Please run TenantSeeder first.');
            return;
        }

        $seededCount = 0;

        // Seed Growth Pods
        $pods = GrowthPod::factory()->count(15)->create();
        $this->command->info("Created {$pods->count()} growth pods.");

        // Add members to pods
        foreach ($pods as $pod) {
            $memberCount = rand(50, 200);
            $podMembers = $tenants->when($tenants->count() > $memberCount, function ($q) use ($memberCount) {
                return $q->take($memberCount);
            })->get();
            
            foreach ($podMembers as $tenant) {
                GrowthPodMember::firstOrCreate([
                    'pod_id' => $pod->id,
                    'tenant_id' => $tenant->id,
                ], [
                    'uid' => \Str::uuid(),
                    'user_id' => $users->where('tenant_id', $tenant->id)->first()?->id ?? $users->random()->id,
                    'role' => ['owner', 'admin', 'moderator', 'member'][array_rand(['owner', 'admin', 'moderator', 'member'])],
                    'joined_at' => now()->subDays(rand(1, 30)),
                ]);
            }
            $seededCount += $podMembers->count();
        }
        $this->command->info("Created Growth Pod Members: {$seededCount}.");

        // Seed Merchant Profiles
        $merchantProfiles = MerchantProfile::factory()->count(25)->create();
        $this->command->info("Created {$merchantProfiles->count()} merchant profiles.");

        // Seed Trust Scores
        foreach ($merchantProfiles as $profile) {
            $scores = [
                'response_rate_score' => rand(60, 100),
                'payment_history_score' => rand(60, 100),
                'collaboration_score' => rand(50, 100),
                'content_quality_score' => rand(60, 100),
            ];
            
            TrustScore::firstOrCreate(
                ['tenant_id' => $profile->tenant_id],
                [
                    'uid' => \Str::uuid(),
                    'total_rank' => rand(1, 50),
                    'response_rate_score' => $scores['response_rate_score'],
                    'payment_history_score' => $scores['payment_history_score'],
                    'collaboration_score' => $scores['collaboration_score'],
                    'content_quality_score' => $scores['content_quality_score'],
                    'overall_score' => array_sum($scores) / count($scores),
                    'details' => json_encode($scores),
                    'calculated_at' => now(),
                ]
            );
        }
        $this->command->info("Created Trust Scores for merchant profiles.");

        // Seed Joint Campaigns
        $campaigns = JointCampaign::factory()->count(10)->create();
        $this->command->info("Created {$campaigns->count()} joint campaigns.");

        // Add members to campaigns
        foreach ($campaigns as $campaign) {
            $memberCount = rand(2, min(10, $campaign->minimum_businesses + 5));
            $joiners = $tenants->whereNotIn('id', [$campaign->created_by])->take($memberCount)->get();
            
            foreach ($joiners as $tenant) {
                JointCampaignMember::firstOrCreate([
                    'campaign_id' => $campaign->id,
                    'tenant_id' => $tenant->id,
                ], [
                    'uid' => \Str::uuid(),
                    'payment_status' => rand(0, 1) ? 'paid' : 'pending',
                    'contribution_amount' => $campaign->budget_per_business * (rand(80, 100) / 100),
                    'payment_reference' => 'PAY-' . rand(10000, 99999),
                    'paid_at' => rand(0, 1) ? now()->subDays(rand(1, 10)) : null,
                    'joined_at' => now()->subDays(rand(1, 14)),
                ]);
            }
        }
        $this->command->info("Created Campaign Members.");

        // Seed Merchant Matches (AI suggestions)
        $matches = MerchantMatch::factory()->count(30)->create();
        $this->command->info("Created {$matches->count()} merchant matches.");

        // Seed Growth Exchange Requests
        $exchangeRequests = GrowthExchangeRequest::factory()->count(15)->create();
        $this->command->info("Created {$exchangeRequests->count()} exchange requests.");

        // Seed Campaign Payments
        foreach ($campaigns as $campaign) {
            $payments = $campaign->payments()->create([
                'uid' => \Str::uuid(),
                'tenant_id' => $campaign->created_by,
                'amount' => $campaign->budget_per_business,
                'payment_method' => fake()->randomElement(['bank_transfer', 'credit_card', 'crypto', 'paypal']),
                'payment_reference' => 'INV-' . rand(100000, 999999),
                'status' => 'completed',
                'payment_details' => [],
                'processed_at' => now()->subDays(rand(1, 7)),
            ]);
        }
        $this->command->info("Created Campaign Payments.");

        $total = GrowthPod::count() + MerchantProfile::count() + TrustScore::count() + 
                 JointCampaign::count() + MerchantMatch::count() + GrowthExchangeRequest::count() + 
                 CampaignPayment::count();

        $this->command->info("Seeding complete! Created {$total} total records.");
    }
}