<?php

namespace Database\Seeders;

use Database\Seeders\Admin\AdminSeeder;
use Database\Seeders\Admin\MailGatewaySeeder;
use Database\Seeders\Admin\PaymentMethodSeeder;
use Database\Seeders\Admin\RoleSeeder;
use Database\Seeders\Admin\SMSGatewaySeeder;
use Database\Seeders\Admin\TemplateSeeder;
use Database\Seeders\Core\LangSeeder;
use Database\Seeders\Core\SettingsSeeder;
use Database\Seeders\FrontendSeeder as SeedersFrontendSeeder;
use Database\Seeders\SLE\ServiceLevelPlansSeeder;
use Database\Seeders\SLE\ServiceLevelTemplatesSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AdminSeeder::class,
            CurrencySeeder::class,
            SettingsSeeder::class,
            LangSeeder::class,
            RoleSeeder::class,
            PaymentMethodSeeder::class,
            TemplateSeeder::class,
            SMSGatewaySeeder::class,
            MailGatewaySeeder::class,
            CountrySeeder::class,
            PackageSeeder::class,
            SeedersFrontendSeeder::class,
            MenuSeeder::class,
            PageSeeder::class,
            TemplateSeeder::class,
            PlatformSeeder::class,
            BlogSeeder::class,
            ServiceLevelPlansSeeder::class,
            ServiceLevelTemplatesSeeder::class,
            GrowthNetworkSeeder::class,
            TenantPlanSeeder::class,
        ]);
    }
}
