<?php

namespace Tests\Feature;

use App\Models\Admin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    /** @var string */
    protected $password = 'password123';

    public function test_user_dashboard_loads_for_authenticated_user(): void
    {
        $tenant = Tenant::factory()->create();
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'password'  => Hash::make($this->password),
        ]);

        $response = $this->actingAs($user, 'web')->get(route('user.home'));

        $response->assertStatus(200);
        $response->assertViewIs('user.app.home');
    }

    public function test_user_dashboard_requires_authentication(): void
    {
        $response = $this->get(route('user.home'));

        $response->assertStatus(302);
    }

    public function test_admin_dashboard_loads_for_authenticated_admin(): void
    {
        $admin = Admin::create([
            'name'     => 'Test Admin',
            'username' => 'testadmin',
            'email'    => 'admin@growthboost.test',
            'password' => Hash::make($this->password),
            'status'   => '1',
        ]);

        $response = $this->actingAs($admin, 'admin')->get(route('admin.home'));

        $response->assertStatus(200);
        $response->assertViewIs('admin.home');
    }

    public function test_admin_dashboard_requires_authentication(): void
    {
        $response = $this->get(route('admin.home'));

        $response->assertStatus(302);
    }

    public function test_user_dashboard_navigation_routes_are_registered(): void
    {
        $routeNames = [
            'user.home',
            'user.profile',
            'user.analytics.index',
            'user.orders.index',
            'user.notification',
            'user.social.account.list',
            'user.plan',
            'user.ticket.list',
            'user.logout',
            'user.create.index',
            'user.store.index',
            'user.pod.index',
            'user.copilot.index',
        ];

        foreach ($routeNames as $name) {
            $this->assertTrue(
                Route::has($name),
                "User dashboard route [{$name}] is not registered"
            );
        }
    }

    public function test_admin_dashboard_navigation_routes_are_registered(): void
    {
        $routeNames = [
            'admin.home',
            'admin.user.list',
            'admin.blog.list',
            'admin.category.list',
            'admin.ticket.list',
            'admin.social.post.list',
            'admin.setting.list',
            'admin.platform.list',
            'admin.role.list',
            'admin.staff.list',
            'admin.template.list',
            'admin.withdraw.list',
            'admin.system.update.init',
        ];

        foreach ($routeNames as $name) {
            $this->assertTrue(
                Route::has($name),
                "Admin dashboard route [{$name}] is not registered"
            );
        }
    }
}
