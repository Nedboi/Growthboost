<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DebugRouteTest extends TestCase
{
    use RefreshDatabase;

    public function test_ping_route_exists(): void
    {
        $routes = app('router')->getRoutes();
        $found = false;
        foreach ($routes as $route) {
            if (str_contains($route->uri(), 'api/ping')) {
                $found = true;
                break;
            }
        }
        $this->assertTrue($found, 'api/ping route not found');
    }

    public function test_ping_route_returns_200(): void
    {
        // Dump all api routes to see exact URIs
        $allRoutes = [];
        foreach (app('router')->getRoutes() as $route) {
            if (str_contains($route->uri(), 'api')) {
                $allRoutes[] = $route->methods()[0] . ' ' . $route->uri();
            }
        }
        fwrite(STDERR, "\n=== ALL API ROUTES (" . count($allRoutes) . ") ===\n" . implode("\n", array_slice($allRoutes, 0, 30)) . "\n=== END ===\n");

        $this->withoutExceptionHandling();
        $response = $this->getJson('/api/ping');
        fwrite(STDERR, "\n=== RESPONSE CONTENT ===\n" . $response->getContent() . "\n=== STATUS: " . $response->getStatusCode() . "\n");
        $response->assertStatus(200);
    }
}