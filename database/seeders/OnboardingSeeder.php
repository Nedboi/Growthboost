<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class OnboardingSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            BusinessTypeSeeder::class,
            BusinessGoalSeeder::class,
            TargetAudienceSeeder::class,
            BrandPersonalitySeeder::class,
        ]);
    }
}