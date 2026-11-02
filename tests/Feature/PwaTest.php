<?php

namespace Tests\Feature;

use Tests\TestCase;

use Illuminate\Foundation\Testing\RefreshDatabase;

class PwaTest extends TestCase
{
    use RefreshDatabase;
    public function test_manifest_is_served_with_valid_payload(): void
    {
        $response = $this->get('/pwa/manifest.json');

        $response->assertOk();
        $this->assertStringContainsString('application/manifest+json', (string) $response->headers->get('Content-Type'));

        $manifest = json_decode($response->getContent(), true);

        $this->assertIsArray($manifest);
        $this->assertNotEmpty($manifest['name']);
        $this->assertNotEmpty($manifest['short_name']);
        $this->assertLessThanOrEqual(12, mb_strlen($manifest['short_name']));
        $this->assertSame('standalone', $manifest['display']);
        $this->assertNotEmpty($manifest['start_url']);
        $this->assertNotEmpty($manifest['scope']);

        // 192 + 512 in both "any" and "maskable" flavours.
        $this->assertCount(4, $manifest['icons']);
        foreach ($manifest['icons'] as $icon) {
            $this->assertStringContainsString('icon', $icon['src']);
            $this->assertSame('image/png', $icon['type']);
            $this->assertMatchesRegularExpression('/^192x192|512x512$/', $icon['sizes']);
            $this->assertContains($icon['purpose'], ['any', 'maskable']);
        }

        // App shortcuts for the primary nav destinations.
        $this->assertNotEmpty($manifest['shortcuts']);
    }

    public function test_manifest_icons_exist_on_disk(): void
    {
        $manifest = json_decode($this->get('/pwa/manifest.json')->getContent(), true);

        $expected = [
            'icon-192.png',
            'icon-512.png',
            'maskable-192.png',
            'maskable-512.png',
        ];

        $this->assertEqualsCanonicalizing(
            $expected,
            array_map(fn ($icon) => basename(parse_url($icon['src'], PHP_URL_PATH)), $manifest['icons'])
        );

        foreach ($expected as $file) {
            $this->assertFileExists(public_path('pwa/icons/' . $file));
        }
    }

    public function test_offline_page_is_served(): void
    {
        $response = $this->get('/pwa/offline');

        $response->assertOk();
        $this->assertStringContainsString('text/html', (string) $response->headers->get('Content-Type'));
        $this->assertStringContainsString('offline', strtolower((string) $response->getContent()));
        $this->assertStringNotContainsString('<script', strtolower((string) $response->getContent()));
    }

    public function test_service_worker_file_exists_at_app_root(): void
    {
        $this->assertFileExists(base_path('sw.js'));
        $content = file_get_contents(base_path('sw.js'));
        $this->assertStringContainsString("addEventListener('fetch'", $content);
        $this->assertStringContainsString("addEventListener('install'", $content);
    }

    public function test_landing_page_renders_install_prompt(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $response->assertSee('rel="manifest"', false);
        $response->assertSee('gb-appinstall-section', false);
        $response->assertSee('data-gb-pwa-install', false);
        $response->assertSee('pwa.js', false);
        $response->assertSee('pwa.css', false);
    }
}
