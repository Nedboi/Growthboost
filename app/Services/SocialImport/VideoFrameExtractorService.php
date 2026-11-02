<?php

namespace App\Services\SocialImport;

use App\Models\SocialContent;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * VideoFrameExtractorService
 *
 * Resolves the "Extract product images" gap for VIDEO posts.
 *
 * Strategy (graceful degradation — never breaks the import pipeline):
 *
 *  1. If ffmpeg is installed on the host AND frame extraction is enabled AND
 *     the platform permits temporary download of merchant-owned video, we
 *     sample still frames across the video duration and store them in the
 *     tenant's media library as product image candidates.
 *
 *  2. Otherwise we return a REFERENCE outcome so callers keep today's
 *     behaviour: the video stays linked as reference media and the merchant
 *     selects a thumbnail / uploads their own asset.
 *
 * Safety properties:
 *  - Only videos from configured extractable platforms are downloaded.
 *  - Size cap + hard process timeout; temp files always cleaned up.
 *  - Every failure mode degrades to 'reference'/'needs_upload', never throws
 *    into the import pipeline.
 */
class VideoFrameExtractorService
{
    /** Result statuses (mirror SocialContent media states where sensible). */
    public const RESULT_EXTRACTED = 'extracted';
    public const RESULT_REFERENCE = 'reference';
    public const RESULT_NEEDS_UPLOAD = 'needs_upload';

    protected ?bool $ffmpegAvailable = null;

    /**
     * Whether ffmpeg can be executed on this host (cached per request).
     */
    public function isFfmpegAvailable(): bool
    {
        if ($this->ffmpegAvailable !== null) {
            return $this->ffmpegAvailable;
        }

        if (! config('social-import.video.frame_extraction_enabled')) {
            return $this->ffmpegAvailable = false;
        }

        try {
            $process = new Process(
                [config('social-import.video.ffmpeg_binary'), '-version'],
                null,
                null,
                null,
                10
            );
            $process->run();

            $available = $process->isSuccessful()
                && str_contains($process->getOutput(), 'ffmpeg version');

            return $this->ffmpegAvailable = $available;
        } catch (\Throwable $e) {
            Log::channel('ai')->info('ffmpeg not available on host', [
                'reason' => $e->getMessage(),
            ]);

            return $this->ffmpegAvailable = false;
        }
    }

    /**
     * Attempt frame extraction for a video post.
     *
     * @return array{status: string, frames: string[], reason?: string}
     */
    public function extractFrames(SocialContent $socialContent): array
    {
        $platform = strtolower((string) $socialContent->platform);
        $videoUrl = $socialContent->media_url ?: $socialContent->thumbnail_url;

        // 1. Feature enabled?
        if (! config('social-import.video.frame_extraction_enabled')) {
            return ['status' => self::RESULT_REFERENCE, 'frames' => [], 'reason' => 'frame_extraction_disabled'];
        }

        // 2. Platform permitted to be temporarily downloaded?
        if (! in_array($platform, (array) config('social-import.video.extractable_platforms'), true)) {
            return ['status' => self::RESULT_REFERENCE, 'frames' => [], 'reason' => 'platform_not_extractable'];
        }

        // 3. Valid URL?
        if (! $videoUrl || ! filter_var($videoUrl, FILTER_VALIDATE_URL)) {
            return ['status' => self::RESULT_NEEDS_UPLOAD, 'frames' => [], 'reason' => 'missing_media_url'];
        }

        // 4. ffmpeg present on host? (checked after input validation so
        //    deterministic guards report their own reasons first)
        if (! $this->isFfmpegAvailable()) {
            return ['status' => self::RESULT_REFERENCE, 'frames' => [], 'reason' => 'ffmpeg_unavailable'];
        }

        $tempDir = null;
        $tempVideo = null;

        try {
            // 5. Download with size guard.
            $response = Http::timeout(60)->get($videoUrl);

            if (! $response->successful()) {
                return ['status' => self::RESULT_NEEDS_UPLOAD, 'frames' => [], 'reason' => 'download_failed'];
            }

            $body = $response->body();

            if (strlen($body) > (int) config('social-import.video.max_video_bytes')) {
                return ['status' => self::RESULT_REFERENCE, 'frames' => [], 'reason' => 'video_too_large'];
            }

            $tempDir = storage_path('app/social-video-'.Str::uuid());
            if (! is_dir($tempDir)) {
                mkdir($tempDir, 0775, true);
            }

            $tempVideo = $tempDir.'/source.mp4';
            file_put_contents($tempVideo, $body);

            // 6. Probe duration (fallback: assume 30s when ffprobe missing).
            $duration = $this->probeDuration($tempVideo)
                ?? (float) config('social-import.video.min_duration_seconds', 2);

            if ($duration < (float) config('social-import.video.min_duration_seconds')) {
                return ['status' => self::RESULT_REFERENCE, 'frames' => [], 'reason' => 'video_too_short'];
            }

            // 7. Sample frames evenly across the duration.
            $maxFrames = max(1, (int) config('social-import.video.max_frames'));
            $stored = [];

            for ($i = 0; $i < $maxFrames; $i++) {
                // Skip the very first instant (often black); spread across duration.
                $offset = $duration * (($i + 0.5) / $maxFrames);

                $framePath = sprintf(
                    'social-imports/tenant-%d/frames/%s-%d.jpg',
                    $socialContent->tenant_id,
                    Str::uuid(),
                    $i
                );

                $localFrame = $tempDir.'/frame-'.$i.'.jpg';

                if (! $this->runFfmpegExtract($tempVideo, $localFrame, $offset)) {
                    continue;
                }

                if (! is_file($localFrame) || filesize($localFrame) === 0) {
                    continue;
                }

                Storage::disk('public')->put($framePath, file_get_contents($localFrame));
                $stored[] = Storage::disk('public')->url($framePath);
            }

            if (empty($stored)) {
                return ['status' => self::RESULT_REFERENCE, 'frames' => [], 'reason' => 'extraction_produced_no_frames'];
            }

            return ['status' => self::RESULT_EXTRACTED, 'frames' => $stored];
        } catch (\Throwable $e) {
            Log::channel('ai')->warning('Video frame extraction failed; falling back to reference media', [
                'tenant_id' => $socialContent->tenant_id,
                'social_content_id' => $socialContent->id,
                'error' => $e->getMessage(),
            ]);

            return ['status' => self::RESULT_REFERENCE, 'frames' => [], 'reason' => 'extraction_error'];
        } finally {
            // Always clean temp artifacts.
            if ($tempDir && is_dir($tempDir)) {
                @unlink($tempVideo);
                foreach (glob($tempDir.'/*') ?: [] as $leftover) {
                    @unlink($leftover);
                }
                @rmdir($tempDir);
            }
        }
    }

    /**
     * Probe video duration in seconds using ffprobe; null when unavailable.
     */
    protected function probeDuration(string $videoPath): ?float
    {
        try {
            $process = new Process(
                [
                    config('social-import.video.ffprobe_binary'),
                    '-v', 'error',
                    '-show_entries', 'format=duration',
                    '-of', 'default=noprint_wrappers=1:nokey=1',
                    $videoPath,
                ],
                null,
                null,
                null,
                (int) config('social-import.video.process_timeout')
            );
            $process->run();

            if (! $process->isSuccessful()) {
                return null;
            }

            $duration = trim($process->getOutput());

            return is_numeric($duration) ? (float) $duration : null;
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Extract a single JPEG frame at the given offset.
     */
    protected function runFfmpegExtract(string $videoPath, string $outputPath, float $offsetSeconds): bool
    {
        try {
            $process = new Process(
                [
                    config('social-import.video.ffmpeg_binary'),
                    '-hide_banner', '-loglevel', 'error',
                    '-ss', number_format($offsetSeconds, 2, '.', ''),
                    '-i', $videoPath,
                    '-frames:v', '1',
                    '-qscale:v', (string) config('social-import.video.jpeg_quality'),
                    '-y',
                    $outputPath,
                ],
                null,
                null,
                null,
                (int) config('social-import.video.process_timeout')
            );
            $process->run();

            return $process->isSuccessful();
        } catch (ProcessTimedOutException) {
            return false;
        } catch (\Throwable) {
            return false;
        }
    }
}