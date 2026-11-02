<?php

use App\Models\AI\ServiceLevelTemplate;
use Illuminate\Database\Seeder;

class ServiceLevelTemplatesSeeder extends Seeder
{
    public function run(): void
    {
        $templates = [
            'restaurant' => [
                'name' => 'Restaurant Template',
                'description' => 'AI services optimized for restaurant businesses',
                'default_activities' => [
                    'daily_menu_updates' => 7,
                    'weekly_specials' => 5,
                    'customer_feedback_surveys' => 3,
                    'social_media_posts' => 14,
                    'review_monitoring' => 7,
                ],
                'time_triggers' => [
                    ['time' => '08:00', 'activity' => 'daily_specials'],
                    ['time' => '12:00', 'activity' => 'social_media_posts'],
                    ['time' => '18:00', 'activity' => 'review_monitoring'],
                ],
                'event_triggers' => [
                    'low_inventory',
                    'high_customer_reviews',
                    'holiday_season',
                    'special_events',
                ],
            ],
            'supermarket' => [
                'name' => 'Supermarket Template',
                'description' => 'AI services optimized for supermarket businesses',
                'default_activities' => [
                    'inventory_reviews' => 7,
                    'pricing_reviews' => 5,
                    'weekly_specials' => 7,
                    'customer_feedback' => 3,
                    'supplier_reviews' => 2,
                ],
                'time_triggers' => [
                    ['time' => '06:00', 'activity' => 'inventory_reviews'],
                    ['time' => '09:00', 'activity' => 'pricing_reviews'],
                    ['time' => '12:00', 'activity' => 'weekly_specials'],
                ],
                'event_triggers' => [
                    'low_stock',
                    'price_competitor_changes',
                    'seasonal_demand',
                ],
            ],
            'pharmacy' => [
                'name' => 'Pharmacy Template',
                'description' => 'AI services optimized for pharmacy businesses',
                'default_activities' => [
                    'inventory_reviews' => 7,
                    'customer_retention' => 5,
                    'health_alerts' => 3,
                    'promotional_campaigns' => 4,
                    'review_monitoring' => 7,
                ],
                'time_triggers' => [
                    ['time' => '08:00', 'activity' => 'inventory_reviews'],
                    ['time' => '10:00', 'activity' => 'health_alerts'],
                    ['time' => '14:00', 'activity' => 'promotional_campaigns'],
                ],
                'event_triggers' => [
                    'prescription_reminders',
                    'vaccine_campaigns',
                    'seasonal_health_products',
                ],
            ],
            'boutique' => [
                'name' => 'Boutique Template',
                'description' => 'AI services optimized for boutique businesses',
                'default_activities' => [
                    'social_media_posts' => 10,
                    'customer_retention' => 4,
                    'upsell_campaigns' => 3,
                    'product_reviews' => 5,
                    'trend_analysis' => 2,
                ],
                'time_triggers' => [
                    ['time' => '09:00', 'activity' => 'social_media_posts'],
                    ['time' => '11:00', 'activity' => 'upsell_campaigns'],
                    ['time' => '15:00', 'activity' => 'product_reviews'],
                ],
                'event_triggers' => [
                    'new_arrivals',
                    'seasonal_collection',
                    'limited_edition_products',
                ],
            ],
            'electronics' => [
                'name' => 'Electronics Template',
                'description' => 'AI services optimized for electronics businesses',
                'default_activities' => [
                    'product_reviews' => 7,
                    'technical_articles' => 3,
                    'comparison_campaigns' => 4,
                    'inventory_reviews' => 5,
                    'customer_support_tickets' => 10,
                ],
                'time_triggers' => [
                    ['time' => '08:00', 'activity' => 'product_reviews'],
                    ['time' => '10:00', 'activity' => 'technical_articles'],
                    ['time' => '14:00', 'activity' => 'comparison_campaigns'],
                ],
                'event_triggers' => [
                    'new_product_launches',
                    'firmware_updates',
                    'black_friday',
                    'tech_news_events',
                ],
            ],
            'furniture' => [
                'name' => 'Furniture Template',
                'description' => 'AI services optimized for furniture businesses',
                'default_activities' => [
                    'virtual_tours' => 5,
                    'customer_testimonials' => 4,
                    'inventory_reviews' => 5,
                    'design_tips' => 3,
                    'seasonal_campaigns' => 4,
                ],
                'time_triggers' => [
                    ['time' => '09:00', 'activity' => 'virtual_tours'],
                    ['time' => '11:00', 'activity' => 'design_tips'],
                    ['time' => '16:00', 'activity' => 'seasonal_campaigns'],
                ],
                'event_triggers' => [
                    'seasonal_decor',
                    'new_collection_launch',
                    'furniture_showroom_events',
                ],
            ],
            'salon' => [
                'name' => 'Salon Template',
                'description' => 'AI services optimized for salon businesses',
                'default_activities' => [
                    'appointment_reminders' => 14,
                    'customer_retention' => 7,
                    'service_reviews' => 5,
                    'loyalty_programs' => 3,
                    'social_media_posts' => 7,
                ],
                'time_triggers' => [
                    ['time' => '08:00', 'activity' => 'appointment_reminders'],
                    ['time' => '12:00', 'activity' => 'loyalty_programs'],
                    ['time' => '18:00', 'activity' => 'social_media_posts'],
                ],
                'event_triggers' => [
                    'new_service_launches',
                    'seasonal_specials',
                    'anniversary_events',
                ],
            ],
            'hotel' => [
                'name' => 'Hotel Template',
                'description' => 'AI services optimized for hotel businesses',
                'default_activities' => [
                    'guest_feedback' => 10,
                    'review_monitoring' => 7,
                    'loyalty_programs' => 5,
                    'upsell_campaigns' => 4,
                    'local_attractions' => 3,
                ],
                'time_triggers' => [
                    ['time' => '10:00', 'activity' => 'guest_feedback'],
                    ['time' => '14:00', 'activity' => 'upsell_campaigns'],
                    ['time' => '18:00', 'activity' => 'local_attractions'],
                ],
                'event_triggers' => [
                    'booking_confirmations',
                    'check_out_follow_ups',
                    'special_events_calendar',
                ],
            ],
            'hospital' => [
                'name' => 'Hospital Template',
                'description' => 'AI services optimized for hospital businesses',
                'default_activities' => [
                    'patient_satisfaction' => 7,
                    'appointment_reminders' => 14,
                    'health_education' => 5,
                    'staff_feedback' => 3,
                    'community_health' => 2,
                ],
                'time_triggers' => [
                    ['time' => '07:00', 'activity' => 'appointment_reminders'],
                    ['time' => '11:00', 'activity' => 'health_education'],
                    ['time' => '16:00', 'activity' => 'patient_satisfaction'],
                ],
                'event_triggers' => [
                    'patient_appointments',
                    'preventive_screenings',
                    'health_campaigns',
                ],
            ],
        ];

        foreach ($templates as $businessType => $template) {
            ServiceLevelTemplate::updateOrCreate(
                ['business_type' => $businessType],
                $template
            );
        }
    }
}