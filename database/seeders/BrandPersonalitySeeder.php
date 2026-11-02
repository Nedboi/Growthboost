<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class BrandPersonalitySeeder extends Seeder
{
    public function run(): void
    {
        $personalities = [
            [
                'value' => 'friendly',
                'label' => 'Friendly',
                'description' => 'Warm, approachable, and easy to talk to',
                'tone_advice' => 'Use casual language, emojis, and conversational style',
                'is_active' => true,
            ],
            [
                'value' => 'luxury',
                'label' => 'Luxury',
                'description' => 'Premium, exclusive, and high-end',
                'tone_advice' => 'Use sophisticated language, formal tone, elegant phrasing',
                'is_active' => true,
            ],
            [
                'value' => 'professional',
                'label' => 'Professional',
                'description' => 'Authoritative, trustworthy, and business-focused',
                'tone_advice' => 'Use clear business language, be concise, maintain credibility',
                'is_active' => true,
            ],
            [
                'value' => 'youthful',
                'label' => 'Youthful',
                'description' => 'Energetic, vibrant, and trendy',
                'tone_advice' => 'Stay current with trends, use modern language, be upbeat',
                'is_active' => true,
            ],
            [
                'value' => 'funny',
                'label' => 'Funny',
                'description' => 'Humorous, entertaining, and playful',
                'tone_advice' => 'Use jokes, puns, and light-hearted language',
                'is_active' => true,
            ],
            [
                'value' => 'minimal',
                'label' => 'Minimal',
                'description' => 'Clean, simple, and straightforward',
                'tone_advice' => 'Be concise, avoid fluff, focus on essentials',
                'is_active' => true,
            ],
            [
                'value' => 'premium',
                'label' => 'Premium',
                'description' => 'High-quality, sophisticated, and exclusive',
                'tone_advice' => 'Emphasize quality, craftsmanship, and premium features',
                'is_active' => true,
            ],
            [
                'value' => 'modern',
                'label' => 'Modern',
                'description' => 'Contemporary, innovative, and forward-thinking',
                'tone_advice' => 'Use tech-savvy language, focus on innovation',
                'is_active' => true,
            ],
            [
                'value' => 'bold',
                'label' => 'Bold',
                'description' => 'Confident, assertive, and powerful',
                'tone_advice' => 'Make strong statements, be decisive, lead with confidence',
                'is_active' => true,
            ],
        ];

        foreach ($personalities as $personality) {
            \DB::table('brand_personalities')->updateOrInsert(
                ['value' => $personality['value']],
                $personality
            );
        }
    }
}