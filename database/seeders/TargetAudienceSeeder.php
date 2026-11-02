<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class TargetAudienceSeeder extends Seeder
{
    public function run(): void
    {
        $audiences = [
            [
                'value' => 'parents',
                'label' => 'Parents',
                'description' => 'Parents with children',
                'age_range' => '25-45',
                'is_active' => true,
            ],
            [
                'value' => 'students',
                'label' => 'Students',
                'description' => 'College and university students',
                'age_range' => '16-25',
                'is_active' => true,
            ],
            [
                'value' => 'professionals',
                'label' => 'Professionals',
                'description' => 'Working professionals',
                'age_range' => '25-50',
                'is_active' => true,
            ],
            [
                'value' => 'businesses',
                'label' => 'Businesses',
                'description' => 'Business-to-business customers',
                'age_range' => 'Adults',
                'is_active' => true,
            ],
            [
                'value' => 'gamers',
                'label' => 'Gamers',
                'description' => 'Gaming enthusiasts',
                'age_range' => '15-35',
                'is_active' => true,
            ],
            [
                'value' => 'gym_learners',
                'label' => 'Gym Lovers',
                'description' => 'Fitness and gym enthusiasts',
                'age_range' => '18-45',
                'is_active' => true,
            ],
            [
                'value' => 'young_adults',
                'label' => 'Young Adults',
                'description' => 'Millennials and Gen Z',
                'age_range' => '18-30',
                'is_active' => true,
            ],
            [
                'value' => 'families',
                'label' => 'Families',
                'description' => 'Family households',
                'age_range' => '25-50',
                'is_active' => true,
            ],
            [
                'value' => 'corporate',
                'label' => 'Corporate',
                'description' => 'Corporate professionals',
                'age_range' => '25-55',
                'is_active' => true,
            ],
            [
                'value' => 'custom',
                'label' => 'Custom',
                'description' => 'Custom target audience',
                'age_range' => 'Any',
                'is_active' => true,
            ],
        ];

        foreach ($audiences as $audience) {
            \DB::table('target_audiences')->updateOrInsert(
                ['value' => $audience['value']],
                $audience
            );
        }
    }
}