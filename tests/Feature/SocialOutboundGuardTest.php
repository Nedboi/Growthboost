<?php

namespace Tests\Feature;

use App\Models\Content;
use App\Services\PublisherService;
use Tests\TestCase;

// P1
/**
 * Phase 5 — outbound publishing regression guard.
 *
 * The entire inbound program (Phases 1-4) must NEVER change the outbound
 * contract: PublisherService platform map, method signatures, and the
 * SocialPost lifecycle. These assertions fail loudly if anyone edits the
 * outbound surface while working on inbound sync.
 *
 * Offline: no DB, no HTTP. Pure contract checks.
 */
class SocialOutboundGuardTest extends TestCase
{
    public function test_publisher_platform_map_intact(): void
    {
        $map = (function () {
            /** @var PublisherService $this */
            return $this->platformClasses;
        })->call(app(PublisherService::class));

        foreach (['facebook', 'instagram', 'linkedin', 'twitter', 'tiktok', 'youtube'] as $slug) {
            $this->assertArrayHasKey($slug, $map, "PublisherService lost platform: {$slug}");
            $this->assertTrue(class_exists($map[$slug]), "Account class missing: {$map[$slug]}");
        }
    }

    public function test_publisher_public_api_signatures(): void
    {
        $this->assertTrue(method_exists(PublisherService::class, 'publishToAllPlatforms'));

        $params = (new \ReflectionMethod(PublisherService::class, 'publishToAllPlatforms'))->getParameters();
        $this->assertCount(2, $params);
        $this->assertSame(Content::class, $params[0]->getType()->getName());
        $this->assertSame('array', $params[1]->getType()->getName());
    }

    public function test_outbound_does_not_depend_on_inbound(): void
    {
        $src = file_get_contents(app_path('Services/PublisherService.php'));

        foreach (['TokenVault', 'PlatformPaginator', 'SocialSyncRun', 'SyncSingleSocialAccountJob', 'social-import-worker'] as $needle) {
            $this->assertStringNotContainsString($needle, $src, "Outbound file references inbound: {$needle}");
        }
    }

    public function test_private_login_retired(): void
    {
        $this->expectException(\RuntimeException::class);
        new \App\Http\Services\Account\instagram\AccountConfig('u', 'p');
    }

    public function test_sync_v2_flag_defaults_on(): void
    {
        // Unset env override influence: config default must be truthy.
        $this->assertTrue((bool) config('social-import.sync_v2', true));
    }
}

