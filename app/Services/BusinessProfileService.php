<?php

namespace App\Services;

use App\Events\BusinessProfileGenerated;
use App\Jobs\GenerateCompetitorAnalysis;
use App\Jobs\GenerateContentStrategyJob;
use App\Jobs\GenerateHashtagLibraryJob;
use App\Jobs\GenerateHealthScoreJob;
use App\Jobs\GenerateTargetAudienceProfileJob;
use App\Models\BusinessProfile;
use App\Models\Tenant;
use App\Repositories\BusinessProfileRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class BusinessProfileService
{
    public function __construct(
        protected BusinessProfileRepository $repository
    ) {}

    public function createFromOnboarding(Tenant $tenant, array $onboardingData): BusinessProfile
    {
        return DB::transaction(function () use ($tenant, $onboardingData) {
            $profile = $this->repository->createForTenant($tenant, [
                'business_name' => $onboardingData['business_name'],
                'business_description' => $onboardingData['business_description'],
                'business_type' => $onboardingData['business_type'],
                'industry' => $onboardingData['industry'] ?? null,
                'target_audiences' => $onboardingData['target_audiences'] ?? null,
                'brand_personality' => $onboardingData['brand_personality'] ?? null,
                'delivery_available' => $onboardingData['delivery_available'] ?? false,
                'delivery_radius' => $onboardingData['delivery_radius'] ?? null,
                'physical_store' => $onboardingData['physical_store'] ?? false,
                'online_only' => $onboardingData['online_only'] ?? false,
                'timezone' => $onboardingData['timezone'] ?? 'UTC',
                'locale' => $onboardingData['locale'] ?? 'en',
            ]);

            $profile->goals()->createMany(
                collect($onboardingData['goals'] ?? [])
                    ->map(fn ($goal, $index) => [
                        'tenant_id' => $tenant->id,
                        'business_profile_id' => $profile->id,
                        'title' => is_array($goal) ? $goal['title'] : $goal,
                        'description' => $goal['description'] ?? null,
                        'priority' => $goal['priority'] ?? 0,
                        'is_custom' => is_array($goal) && ($goal['is_custom'] ?? false),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ])
                    ->values()
                    ->all()
            );

            if (isset($onboardingData['locations'])) {
                foreach ($onboardingData['locations'] as $location) {
                    $profile->locations()->create([
                        'tenant_id' => $tenant->id,
                        'country' => $location['country'],
                        'state' => $location['state'] ?? null,
                        'city' => $location['city'] ?? null,
                        'latitude' => $location['latitude'] ?? null,
                        'longitude' => $location['longitude'] ?? null,
                        'delivery_radius' => $location['delivery_radius'] ?? null,
                        'delivery_available' => $location['delivery_available'] ?? false,
                        'physical_store' => $location['physical_store'] ?? false,
                        'address_line1' => $location['address_line1'] ?? null,
                        'address_line2' => $location['address_line2'] ?? null,
                        'postal_code' => $location['postal_code'] ?? null,
                    ]);
                }
            }

            if (isset($onboardingData['social_accounts'])) {
                foreach ($onboardingData['social_accounts'] as $account) {
                    $profile->socialAccounts()->create([
                        'tenant_id' => $tenant->id,
                        'platform' => $account['platform'],
                        'account_name' => $account['account_name'] ?? null,
                        'username' => $account['username'] ?? null,
                        'access_token' => $account['access_token'] ?? null,
                        'refresh_token' => $account['refresh_token'] ?? null,
                        'is_connected' => $account['is_connected'] ?? false,
                        'is_verified' => $account['is_verified'] ?? false,
                    ]);
                }
            }

            \event(new BusinessProfileGenerated($profile));

            return $profile;
        });
    }

    public function update(BusinessProfile $profile, array $data): bool
    {
        return $profile->update($data);
    }

    public function completeOnboarding(BusinessProfile $profile): void
    {
        $profile->update(['profile_completed_at' => now()]);

        \event(new BusinessProfileGenerated($profile));
    }

    public function generateInitialProfile(BusinessProfile $profile): void
    {
        $profile->update([
            'brand_voice' => $this->generateBrandVoice($profile),
            'competitor_profiles' => $this->getCompetitorData($profile),
            'hashtag_library' => $this->generateHashtagLibrary($profile),
            'content_strategy' => $this->generateContentStrategy($profile),
        ]);
    }

    protected function generateBrandVoice(BusinessProfile $profile): string
    {
        $personalities = $profile->brand_personality ?? ['professional'];
        $descriptions = $profile->business_description ?? '';

        return "Based on our analysis, {$profile->business_name} should use a " .
            implode(', ', $personalities) . " tone in their communications. " .
            ($descriptions ? "This aligns with: {$descriptions}" : '');
    }

    protected function getCompetitorData(BusinessProfile $profile): ?array
    {
        return [
            'competitors_identified' => true,
            'competitive_analysis_date' => now(),
            'recommendations' => [],
        ];
    }

    protected function generateHashtagLibrary(BusinessProfile $profile): array
    {
        $platform = $profile->business_type ?? 'general';
        $tags = [
            'core' => ['#business', '#growth', '#success'],
            'industry' => ["#{$platform}", "#{$platform}boost", "#{$platform}growth"],
            'targeting' => $profile->target_audiences ?? ['#business'],
        ];

        return $tags;
    }

    protected function generateContentStrategy(BusinessProfile $profile): array
    {
        return [
            'frequency' => '3 posts per week',
            'best_times' => ['9:00 AM', '12:00 PM', '6:00 PM'],
            'content_types' => ['educational', 'promotional', 'behind_the_scenes'],
            'platforms' => ['instagram', 'facebook', 'website'],
        ];
    }

    public function dispatchAIWorkers(Tenant $tenant): void
    {
        if ($tenant->businessProfiles()->exists()) {
            $profile = $tenant->businessProfiles()->first();

            GenerateCompetitorAnalysis::dispatch($tenant);
            GenerateHashtagLibraryJob::dispatch($tenant);
            GenerateContentStrategyJob::dispatch($tenant);
            GenerateTargetAudienceProfileJob::dispatch($tenant);
            GenerateHealthScoreJob::dispatch($tenant);
        }
    }
}