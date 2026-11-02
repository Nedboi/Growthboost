<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class BusinessTypeSeeder extends Seeder
{
    public function run(): void
    {
        $types = [
            ['value' => 'supermarket', 'label' => 'Supermarket', 'icon' => 'house-door', 'is_active' => true],
            ['value' => 'restaurant', 'label' => 'Restaurant', 'icon' => 'store', 'is_active' => true],
            ['value' => 'boutique', 'label' => 'Boutique', 'icon' => 'shop', 'is_active' => true],
            ['value' => 'pharmacy', 'label' => 'Pharmacy', 'icon' => 'heart-pulse', 'is_active' => true],
            ['value' => 'electronics', 'label' => 'Electronics', 'icon' => 'device-tablet', 'is_active' => true],
            ['value' => 'fashion', 'label' => 'Fashion', 'icon' => 'shuttle-row', 'is_active' => true],
            ['value' => 'beauty', 'label' => 'Beauty', 'icon' => 'brush', 'is_active' => true],
            ['value' => 'furniture', 'label' => 'Furniture', 'icon' => 'chair', 'is_active' => true],
            ['value' => 'services', 'label' => 'Services', 'icon' => 'briefcase', 'is_active' => true],
            ['value' => 'other', 'label' => 'Other', 'icon' => 'plus-square', 'is_active' => true],
        ];

        foreach ($types as $type) {
            \DB::table('business_types')->updateOrInsert(
                ['value' => $type['value']],
                $type
            );
        }
    }
}