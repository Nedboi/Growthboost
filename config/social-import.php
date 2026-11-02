<?php

/**
 * Social Import configuration.
 *
 * Video handling:
 *  "Extract product images" from social VIDEOS requires ffmpeg on the host.
 *  When ffmpeg is available and frame extraction is enabled, GrowthBoost
 *  downloads a permitted video (merchant-owned content from Meta platforms),
 *  samples still frames at intervals, and offers them as product image
 *  candidates on the draft.
 *
 *  When ffmpeg is NOT available (or extraction fails / is disabled), videos
 *  fall back to REFERENCE media: the post stays linked as reference and the
 *  merchant picks a thumbnail or uploads their own asset. Nothing breaks.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Social sync v2 (Phases 2-4) feature flag
    |--------------------------------------------------------------------------
    |
    | SOCIAL_SYNC_V2=true (default): TokenVault proactive refresh, cursor
    | pagination, per-run observability, webhook fast-path + backfill.
    |
    | =false: legacy single-page sync with fail-on-expired-token behaviour.
    | Keep false ONLY as an emergency kill-switch while diagnosing a live
    | incident. The sync worker checks this flag on every run.
    |
    */
    'sync_v2' => env('SOCIAL_SYNC_V2', true),

    'video' => [
        // Master switch for automatic frame extraction during import.
        'frame_extraction_enabled' => env('SOCIAL_VIDEO_FRAME_EXTRACTION', true),

        // ffmpeg binary path. On Windows set e.g. C:\ffmpeg\bin\ffmpeg.exe,
        // on Linux the default "ffmpeg" resolved from PATH is used.
        'ffmpeg_binary' => env('FFMPEG_BINARY', 'ffmpeg'),

        'ffprobe_binary' => env('FFPROBE_BINARY', 'ffprobe'),

        // Number of candidate frames to sample across the video duration.
        'max_frames' => env('SOCIAL_VIDEO_MAX_FRAMES', 4),

        // Never process videos larger than this (bytes). Default 64 MB.
        'max_video_bytes' => env('SOCIAL_VIDEO_MAX_BYTES', 64 * 1024 * 1024),

        // Hard timeout for each ffmpeg invocation (seconds).
        'process_timeout' => env('SOCIAL_VIDEO_TIMEOUT', 120),

        // Minimum plausible video length (seconds) before sampling.
        'min_duration_seconds' => 2,

        // Output quality for extracted JPEG frames.
        'jpeg_quality' => 4, // ffmpeg -qscale:v range 2 (best) .. 31 (worst)

        // Platforms whose videos we may temporarily download for frame
        // extraction. These are platforms where the merchant authenticated
        // their own account and the media is theirs. TikTok covers remain
        // references unless explicitly enabled here.
        'extractable_platforms' => ['instagram', 'facebook'],
    ],

];