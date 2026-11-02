<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;

class PwaController extends Controller
{
    /**
     * Serve the web app manifest.
     *
     * Built at runtime so every URL is absolute and follows the configured
     * ASSET_URL / APP_URL (this app is typically deployed on a sub-path such
     * as /GrowthBoost, so relative icon paths would break).
     */
    public function manifest(): JsonResponse
    {
        $name = site_settings('user_site_name', site_settings('site_name'));
        $shortName = mb_substr((string) ($name ?: 'GrowthBoost'), 0, 12);
        $theme = site_settings('primary_color') ?: '#7f56d9';

        $icons = [
            [
                'src' => asset('public/pwa/icons/icon-192.png'),
                'sizes' => '192x192',
                'type' => 'image/png',
                'purpose' => 'any',
            ],
            [
                'src' => asset('public/pwa/icons/icon-512.png'),
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'any',
            ],
            [
                'src' => asset('public/pwa/icons/maskable-192.png'),
                'sizes' => '192x192',
                'type' => 'image/png',
                'purpose' => 'maskable',
            ],
            [
                'src' => asset('public/pwa/icons/maskable-512.png'),
                'sizes' => '512x512',
                'type' => 'image/png',
                'purpose' => 'maskable',
            ],
        ];

        $shortcuts = [
            [
                'name' => translate('Dashboard'),
                'short_name' => translate('Home'),
                'url' => route('user.home'),
                'icons' => [['src' => asset('public/pwa/icons/icon-192.png'), 'sizes' => '192x192']],
            ],
            [
                'name' => translate('Create'),
                'short_name' => translate('Create'),
                'url' => route('user.create.index'),
                'icons' => [['src' => asset('public/pwa/icons/icon-192.png'), 'sizes' => '192x192']],
            ],
            [
                'name' => translate('Community'),
                'short_name' => translate('POD'),
                'url' => route('user.pod.index'),
                'icons' => [['src' => asset('public/pwa/icons/icon-192.png'), 'sizes' => '192x192']],
            ],
            [
                'name' => translate('Store'),
                'short_name' => translate('Store'),
                'url' => route('user.store.index'),
                'icons' => [['src' => asset('public/pwa/icons/icon-192.png'), 'sizes' => '192x192']],
            ],
        ];

        $manifest = [
            'id' => route('home'),
            'name' => ($name ?: 'GrowthBoost') . ' — ' . translate('AI Business Growth Platform'),
            'short_name' => $shortName,
            'description' => translate('AI-powered business growth platform: marketing, content, store and community in one app.'),
            'start_url' => route('user.home'),
            'scope' => url('/'),
            'display' => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation' => 'portrait-primary',
            'background_color' => '#f4f5fa',
            'theme_color' => $theme,
            'lang' => app()->getLocale(),
            'dir' => 'ltr',
            'categories' => ['business', 'productivity', 'shopping'],
            'icons' => $icons,
            'shortcuts' => $shortcuts,
            'prefer_related_applications' => false,
        ];

        return response()->json($manifest, 200, [
            'Content-Type' => 'application/manifest+json; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    }

    /**
     * Offline fallback page (static HTML, no session/DB dependency so the
     * service worker can always serve it).
     */
    public function offline(): Response
    {
        $path = public_path('pwa/offline.html');

        if (! is_file($path)) {
            abort(404);
        }

        return response(file_get_contents($path), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }
}
