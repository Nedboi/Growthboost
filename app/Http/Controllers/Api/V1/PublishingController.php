<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Jobs\PublishingJob;
use App\Models\Content;
use App\Models\ContentPlatformVersion;
use App\Services\PlatformAdaptationService;
use App\Services\TenantService;
use Illuminate\Http\Request;

class PublishingController extends Controller
{
    public function __construct(
        protected PlatformAdaptationService $adaptationService,
        protected TenantService $tenantService
    ) {}

    public function publish(Request $request, Content $content)
    {
        $validated = $request->validate([
            'platforms' => 'nullable|array',
            'platforms.*' => 'string|in:facebook,instagram,linkedin,x,tiktok,google_business',
            'schedule_for' => 'nullable|date',
            'platform_versions' => 'nullable|array',
        ]);

        // Check usage limits
        if (! $this->tenantService->checkUsageLimit('posts')) {
            return response()->json([
                'error' => 'Post publishing limit reached for this month',
            ], 403);
        }

        // If scheduling
        if (isset($validated['schedule_for'])) {
            return $this->schedule($request, $content);
        }

        // Create platform versions
        $platforms = $validated['platforms'] ?? $this->adaptationService->getAvailablePlatforms();
        $adaptedContent = $this->adaptationService->adaptContent($content);

        foreach ($platforms as $platform) {
            $data = $adaptedContent[$platform] ?? [];

            ContentPlatformVersion::create(array_merge($data, [
                'content_id' => $content->id,
                'platform' => $platform,
                'status' => 'pending',
            ]));
        }

        // Dispatch publishing job
        PublishingJob::dispatch($content, $platforms);

        return response()->json([
            'status' => 'publishing_started',
            'platforms' => $platforms,
        ]);
    }

    public function schedule(Request $request, Content $content)
    {
        $validated = $request->validate([
            'schedule_for' => 'required|date|after:now',
            'platforms' => 'nullable|array',
            'platforms.*' => 'string|in:facebook,instagram,linkedin,x,tiktok,google_business',
        ]);

        $platforms = $validated['platforms'] ?? $this->adaptationService->getAvailablePlatforms();
        $adaptedContent = $this->adaptationService->adaptContent($content);

        foreach ($platforms as $platform) {
            $data = $adaptedContent[$platform] ?? [];

            ContentPlatformVersion::create(array_merge($data, [
                'content_id' => $content->id,
                'platform' => $platform,
                'status' => 'scheduled',
                'scheduled_at' => $validated['schedule_for'],
            ]));
        }

        return response()->json([
            'status' => 'scheduled',
            'scheduled_for' => $validated['schedule_for'],
            'platforms' => $platforms,
        ]);
    }

    public function adapt(Content $content)
    {
        $adaptedContent = $this->adaptationService->adaptContent($content);

        return response()->json($adaptedContent);
    }
}
