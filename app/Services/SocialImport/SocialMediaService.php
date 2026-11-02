<?php

namespace App\Services\SocialImport;

use App\Models\SocialContent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * SocialMediaService
 *
 * Handles social media assets according to each platform's API permissions
 * and terms of service:
 *
 *  - Instagram / Facebook (Meta Graph API): media URLs returned by the API
 *    are temporary CDN links. Where the merchant's granted permissions allow
 *    it, we may copy an image into the tenant's GrowthBoost media library so
 *    product listings survive link expiry. This is a permitted use of media
 *    the merchant already owns/controls via their authorized account.
 *  - TikTok (Display API): cover images are provided for display purposes.
 *    We keep them as references by default; copying is opt-in per tenant.
 *  - Videos are NEVER re-hosted. The original post is shown as reference and
 *    the merchant can choose "use video as product media" (link) or upload
 *    their own asset.
 *
 * We never bypass signed-URL expiration or platform restrictions, and we
 * never scrape.
 */
class SocialMediaService
{
    /** Max size (bytes) we will import — keeps memory sane. */
    protected int $maxImageBytes = 8 * 1024 * 1024; // 8 MB

    /**
     * Attempt to import the post's primary image into the tenant media
     * library. Returns one of:
     *   - ['status' => 'imported', 'path' => ..., 'url' => ...]
     *   - ['status' => 'reference']   (kept as platform URL only)
     *   - ['status' => 'needs_upload']
     *
     * For VIDEO posts we additionally attempt ffmpeg frame extraction
     * ("Extract product images"). When ffmpeg is unavailable on the host —
     * or the platform/size/URL guards fail — the video degrades gracefully
     * to REFERENCE media with thumbnail selection (previous behaviour).
     */
    public function importMedia(SocialContent $socialContent): array
    {
        $platform = strtolower($socialContent->platform);
        $mediaUrl = $socialContent->media_url ?: $socialContent->thumbnail_url;

        // Videos: attempt frame extraction, otherwise stay a reference.
        if ($socialContent->post_type === 'video') {
            return $this->handleVideoMedia($socialContent);
        }

        if (!$mediaUrl || !filter_var($mediaUrl, FILTER_VALIDATE_URL)) {
            return ['status' => SocialContent::MEDIA_NEEDS_UPLOAD];
        }

        // Only images from Meta platforms are imported by default.
        // TikTok covers stay as references unless explicitly enabled.
        $importable = in_array($platform, ['instagram', 'facebook'], true);

        if (!$importable) {
            return ['status' => SocialContent::MEDIA_REFERENCE];
        }

        try {
            $response = Http::timeout(30)->get($mediaUrl);

            if (!$response->successful()) {
                return ['status' => SocialContent::MEDIA_NEEDS_UPLOAD];
            }

            $body = $response->body();

            if (strlen($body) > $this->maxImageBytes) {
                return ['status' => SocialContent::MEDIA_NEEDS_UPLOAD];
            }

            $extension = $this->guessExtension($response->header('Content-Type'), $mediaUrl);
            $path = sprintf('social-imports/tenant-%d/%s.%s', $socialContent->tenant_id, Str::uuid(), $extension);

            Storage::disk('public')->put($path, $body);

            $socialContent->update([
                'media_storage' => SocialContent::MEDIA_IMPORTED,
                'local_media_path' => $path,
            ]);

            return [
                'status' => SocialContent::MEDIA_IMPORTED,
                'path' => $path,
                'url' => Storage::disk('public')->url($path),
            ];
        } catch (\Throwable $e) {
            Log::warning('Social media import failed', [
                'tenant_id' => $socialContent->tenant_id,
                'social_content_id' => $socialContent->id,
                'error' => $e->getMessage(),
            ]);

            return ['status' => SocialContent::MEDIA_NEEDS_UPLOAD];
        }
    }

    /**
     * Video handling: try ffmpeg frame extraction first; degrade to
     * reference media (thumbnail selection) when unavailable.
     */
    protected function handleVideoMedia(SocialContent $socialContent): array
    {
        /** @var VideoFrameExtractorService $extractor */
        $extractor = app(VideoFrameExtractorService::class);

        $result = $extractor->extractFrames($socialContent);

        if ($result['status'] === VideoFrameExtractorService::RESULT_EXTRACTED && ! empty($result['frames'])) {
            // Remember the extracted candidates on the post for review UI.
            $socialContent->update([
                'media_storage' => SocialContent::MEDIA_IMPORTED,
                'extracted_frames' => $result['frames'],
            ]);

            return [
                'status' => SocialContent::MEDIA_IMPORTED,
                'frames' => $result['frames'],
                'url' => $result['frames'][0],
                'source' => 'video_frames',
            ];
        }

        Log::channel('ai')->info('Video kept as reference media', [
            'tenant_id' => $socialContent->tenant_id,
            'social_content_id' => $socialContent->id,
            'reason' => $result['reason'] ?? 'unknown',
        ]);

        return ['status' => SocialContent::MEDIA_REFERENCE, 'reason' => $result['reason'] ?? null];
    }

    /**
     * Resolve the best available image URL for a draft:
     * locally imported copy first, then the platform reference URL.
     */
    public function resolveImageUrl(SocialContent $socialContent): ?string
    {
        if ($socialContent->media_storage === SocialContent::MEDIA_IMPORTED && $socialContent->local_media_path) {
            return Storage::disk('public')->url($socialContent->local_media_path);
        }

        return $socialContent->thumbnail_url ?: $socialContent->media_url;
    }

    protected function guessExtension(?string $contentType, string $url): string
    {
        $map = [
            'image/jpeg' => 'jpg',
            'image/jpg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'image/gif' => 'gif',
        ];

        if ($contentType && isset($map[strtolower($contentType)])) {
            return $map[strtolower($contentType)];
        }

        $ext = strtolower(pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));

        return in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'gif'], true) ? ($ext === 'jpeg' ? 'jpg' : $ext) : 'jpg';
    }
}