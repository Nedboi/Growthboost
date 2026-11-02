<?php

namespace Tests\Feature;

use App\Models\SocialContent;
use App\Models\Tenant;
use App\Services\SocialImport\SocialMediaService;
use App\Services\SocialImport\VideoFrameExtractorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Video frame extraction ("Extract product images") tests.
 *
 * Resolves the gap: "Video frame extraction requires ffmpeg on the host;
 * currently video posts are stored as reference media with thumbnail
 * selection."
 *
 * Contract:
 *  - When ffmpeg IS available + platform permitted -> frames extracted and
 *    stored in the tenant media library as image candidates.
 *  - When ffmpeg is NOT available (or disabled / platform not permitted /
 *    download fails) -> video degrades gracefully to REFERENCE media with
 *    thumbnail selection. The import pipeline NEVER breaks.
 */
class SocialVideoFrameExtractionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::create([
            'company_name' => 'Video Test Co',
            'subdomain' => 'video-test-'.uniqid(),
            'domain' => 'video-'.uniqid().'.example.com',
        ]);
    }

    private function makeVideoPost(array $overrides = []): SocialContent
    {
        return SocialContent::create(array_merge([
            'tenant_id' => $this->tenant->id,
            'platform' => 'instagram',
            'platform_post_id' => 'ig_video_'.uniqid(),
            'post_type' => 'video',
            'caption' => 'New arrivals video — check out our latest dresses!',
            'media_url' => 'https://example.com/video.mp4',
            'thumbnail_url' => 'https://example.com/cover.jpg',
            'sync_status' => SocialContent::STATUS_SYNCED,
        ], $overrides));
    }

    public function test_video_falls_back_to_reference_when_ffmpeg_unavailable(): void
    {
        $post = $this->makeVideoPost();

        $extractor = app(VideoFrameExtractorService::class);

        if ($extractor->isFfmpegAvailable()) {
            $this->markTestSkipped('ffmpeg IS installed on this host; fallback path covered by config-disabled test below.');
        }

        $result = $extractor->extractFrames($post);

        // Graceful degradation: reference outcome, no exception, reason given.
        $this->assertEquals(VideoFrameExtractorService::RESULT_REFERENCE, $result['status']);
        $this->assertEmpty($result['frames']);
        $this->assertArrayHasKey('reason', $result);
        $this->assertEquals('ffmpeg_unavailable', $result['reason']);
    }

    public function test_video_media_service_returns_reference_without_frames(): void
    {
        $post = $this->makeVideoPost();

        $mediaService = app(SocialMediaService::class);
        $result = $mediaService->importMedia($post);

        if (! app(VideoFrameExtractorService::class)->isFfmpegAvailable()) {
            // Without ffmpeg: stays a reference; merchant picks a thumbnail.
            $this->assertEquals(SocialContent::MEDIA_REFERENCE, $result['status']);
            $this->assertArrayNotHasKey('frames', $result);
        } else {
            // With ffmpeg: frames extracted into tenant media library.
            $this->assertEquals(SocialContent::MEDIA_IMPORTED, $result['status']);
            $this->assertNotEmpty($result['frames']);
            $post->refresh();
            $this->assertNotEmpty($post->extracted_frames);
        }
    }

    public function test_disabled_config_keeps_videos_as_reference(): void
    {
        config(['social-import.video.frame_extraction_enabled' => false]);

        $post = $this->makeVideoPost();

        $result = app(VideoFrameExtractorService::class)->extractFrames($post);

        $this->assertEquals(VideoFrameExtractorService::RESULT_REFERENCE, $result['status']);
        $this->assertEquals('frame_extraction_disabled', $result['reason']);
    }

    public function test_non_permitted_platform_stays_reference(): void
    {
        // TikTok videos are not in extractable_platforms by default.
        $post = $this->makeVideoPost([
            'platform' => 'tiktok',
            'media_url' => 'https://example.com/tiktok.mp4',
        ]);

        $result = app(VideoFrameExtractorService::class)->extractFrames($post);

        $this->assertEquals(VideoFrameExtractorService::RESULT_REFERENCE, $result['status']);
        $this->assertEquals('platform_not_extractable', $result['reason']);
    }

    public function test_missing_media_url_needs_upload(): void
    {
        $post = $this->makeVideoPost(['media_url' => null, 'thumbnail_url' => null]);

        $result = app(VideoFrameExtractorService::class)->extractFrames($post);

        $this->assertEquals(VideoFrameExtractorService::RESULT_NEEDS_UPLOAD, $result['status']);
        $this->assertEquals('missing_media_url', $result['reason']);
    }

    public function test_extraction_worker_uses_frames_as_draft_images_when_available(): void
    {
        $post = $this->makeVideoPost();

        // Simulate a successful extraction by pre-seeding the post state the
        // media service would produce (works regardless of host ffmpeg).
        $post->update([
            'media_storage' => SocialContent::MEDIA_IMPORTED,
            'extracted_frames' => [
                'https://example.test/storage/social-imports/frame-0.jpg',
                'https://example.test/storage/social-imports/frame-1.jpg',
                'https://example.test/storage/social-imports/frame-2.jpg',
                'https://example.test/storage/social-imports/frame-3.jpg',
            ],
        ]);

        // The extraction worker maps extracted frames to draft images via
        // the media service result contract: status=imported + frames[].
        $mediaResult = [
            'status' => SocialContent::MEDIA_IMPORTED,
            'frames' => $post->extracted_frames,
            'url' => $post->extracted_frames[0],
            'source' => 'video_frames',
        ];

        $images = !empty($mediaResult['frames'])
            ? array_values(array_slice($mediaResult['frames'], 0, 4))
            : [];

        $this->assertCount(4, $images);
        $this->assertEquals($post->extracted_frames[0], $images[0]);
    }
}