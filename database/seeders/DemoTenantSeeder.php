<?php

namespace Database\Seeders;

use App\Enums\StatusEnum;
use App\Models\Admin;
use App\Models\Tenant;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DemoTenantSeeder extends Seeder
{
    /**
     * Seed the admin, a demo tenant, and a tenant user.
     */
    public function run(): void
    {
        // 1. Create the super admin (if not exists)
        Admin::firstOrCreate(['super_admin' => StatusEnum::true->status()], [
            'username'          => 'admin',
            'name'              => 'superadmin',
            'phone'             => '011111111',
            'email'             => 'admin@gmail.com',
            'email_verified_at' => Carbon::now(),
            'password'          => Hash::make('123123'),
            'status'            => StatusEnum::true->status(),
        ]);

        // 2. Create a demo tenant (if not exists)
        $tenant = Tenant::firstOrCreate(
            ['subdomain' => 'demo'],
            [
                'company_name'        => 'Demo Company',
                'domain'              => 'demo.localhost',
                'primary_color'       => '#7f56d9',
                'secondary_color'     => '#ffbf00',
                'timezone'            => 'UTC',
                'locale'              => 'en',
                'trial_ends_at'       => Carbon::now()->addDays(30),
                'subscription_ends_at'=> Carbon::now()->addDays(30),
            ]
        );

        // 3. Create a tenant user (if not exists)
        User::firstOrCreate(
            ['email' => 'tenant@demo.com'],
            [
                'tenant_id'         => $tenant->id,
                'name'              => 'Demo Tenant User',
                'username'          => 'tenant',
                'phone'             => '011111112',
                'email_verified_at' => Carbon::now(),
                'password'          => Hash::make('123123'),
                'status'            => StatusEnum::true->status(),
            ]
        );
    }
}