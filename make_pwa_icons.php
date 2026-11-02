<?php
/**
 * One-off generator for the GrowthBoost PWA icon set.
 * Renders the brand logo centred on a brand-gradient rounded canvas and
 * writes every icon size the manifest / apple-touch meta need.
 *
 * Usage: php make_pwa_icons.php
 */

$src = __DIR__ . '/public/images/growthboost-logo.png';
$outDir = __DIR__ . '/public/pwa/icons';

if (! extension_loaded('gd')) {
    fwrite(STDERR, "GD extension is required.\n");
    exit(1);
}
if (! is_file($src)) {
    fwrite(STDERR, "Source logo not found: {$src}\n");
    exit(1);
}
if (! is_dir($outDir)) {
    mkdir($outDir, 0755, true);
}

$info = getimagesize($src);
$srcImg = match ($info[2]) {
    IMAGETYPE_PNG => imagecreatefrompng($src),
    IMAGETYPE_JPEG => imagecreatefromjpeg($src),
    IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? imagecreatefromwebp($src) : null,
    default => null,
};
if (! $srcImg) {
    fwrite(STDERR, "Unsupported logo format.\n");
    exit(1);
}
imagealphablending($srcImg, true);
imagesavealpha($srcImg, true);

/**
 * Draw a squircle-ish rounded rect (radius ratio of the side).
 */
function gb_round_rect($im, int $size, float $radiusRatio, array $from, array $to): void
{
    $radius = (int) round($size * $radiusRatio);
    // Diagonal brand gradient: #9b7bf0 -> #53389f
    $gradient = imagecreatetruecolor($size, $size);
    $x1 = 0;
    $y1 = 0;
    $x2 = $size;
    $y2 = $size;
    $c1 = imagecolorallocate($gradient, $from[0], $from[1], $from[2]);
    $c2 = imagecolorallocate($gradient, $to[0], $to[1], $to[2]);
    imagefilledrectangle($gradient, 0, 0, $size, $size, $c1);
    for ($i = 0; $i < $size; $i++) {
        $t = $i / max(1, $size - 1);
        $r = (int) round($from[0] + ($to[0] - $from[0]) * $t);
        $g = (int) round($from[1] + ($to[1] - $from[1]) * $t);
        $b = (int) round($from[2] + ($to[2] - $from[2]) * $t);
        $line = imagecolorallocate($gradient, $r, $g, $b);
        imageline($gradient, $x1, $i, $x2, $i, $line);
    }

    $mask = imagecreatetruecolor($size, $size);
    imagealphablending($mask, false);
    imagesavealpha($mask, true);
    $transparent = imagecolorallocatealpha($mask, 0, 0, 0, 127);
    imagefilledrectangle($mask, 0, 0, $size, $size, $transparent);
    imagealphablending($mask, true);
    $white = imagecolorallocate($mask, 255, 255, 255);
    imagefilledrectangle($mask, $radius, 0, $size - $radius, $size, $white);
    imagefilledrectangle($mask, 0, $radius, $size, $size - $radius, $white);
    imagefilledellipse($mask, $radius, $radius, $radius * 2, $radius * 2, $white);
    imagefilledellipse($mask, $size - $radius, $radius, $radius * 2, $radius * 2, $white);
    imagefilledellipse($mask, $radius, $size - $radius, $radius * 2, $radius * 2, $white);
    imagefilledellipse($mask, $size - $radius, $size - $radius, $radius * 2, $radius * 2, $white);

    imagecopy($im, $gradient, 0, 0, 0, 0, $size, $size);
    imagecolortransparent($im, imagecolorallocatealpha($im, 0, 0, 0, 127));
    // Apply rounded corners via the mask alpha.
    for ($y = 0; $y < $size; $y++) {
        for ($x = 0; $x < $size; $x++) {
            $rgb = imagecolorat($mask, $x, $y);
            $a = ($rgb >> 24) & 0x7F;
            if ($a > 0) {
                $dst = imagecolorat($im, $x, $y);
                $dr = $dst & 0xFF;
                $dg = ($dst >> 8) & 0xFF;
                $db = ($dst >> 16) & 0xFF;
                $alpha = $a / 127;
                $nr = (int) round($dr * (1 - $alpha));
                $ng = (int) round($dg * (1 - $alpha));
                $nb = (int) round($db * (1 - $alpha));
                imagesetpixel($im, $x, $y, imagecolorallocatealpha($im, $nr, $ng, $nb, 0));
            }
        }
    }

    imagedestroy($gradient);
    imagedestroy($mask);
}

/**
 * Compose one icon: gradient rounded canvas + centred logo (cover ratio).
 * $fill = fraction of the canvas the logo may occupy (maskable icons need <= 0.62).
 */
function gb_make_icon($srcImg, int $size, float $fill, bool $maskable, string $path): void
{
    $im = imagecreatetruecolor($size, $size);
    imagealphablending($im, true);
    imagesavealpha($im, true);

    gb_round_rect($im, $size, $maskable ? 0.0 : 0.22, [155, 123, 240], [83, 56, 159]);

    $sw = imagesx($srcImg);
    $sh = imagesy($srcImg);
    $box = (int) round($size * $fill);
    $scale = min($box / $sw, $box / $sh);
    $dw = max(1, (int) round($sw * $scale));
    $dh = max(1, (int) round($sh * $scale));
    $dx = (int) round(($size - $dw) / 2);
    $dy = (int) round(($size - $dh) / 2);

    imagecopyresampled($im, $srcImg, $dx, $dy, 0, 0, $dw, $dh, $sw, $sh);
    imagepng($im, $path, 9);
    imagedestroy($im);
    echo "wrote {$path}\n";
}

// Regular icons ("any"): rounded corners, generous logo.
gb_make_icon($srcImg, 192, 0.72, false, $outDir . '/icon-192.png');
gb_make_icon($srcImg, 512, 0.72, false, $outDir . '/icon-512.png');
gb_make_icon($srcImg, 96, 0.72, false, $outDir . '/icon-96.png');

// Maskable icons ("maskable"): full-bleed background, logo inside the safe zone.
gb_make_icon($srcImg, 192, 0.58, true, $outDir . '/maskable-192.png');
gb_make_icon($srcImg, 512, 0.58, true, $outDir . '/maskable-512.png');

// Apple touch icon: opaque, 180x180, rounded corners.
$apple = imagecreatetruecolor(180, 180);
imagealphablending($apple, true);
imagesavealpha($apple, true);
gb_round_rect($apple, 180, 0.22, [155, 123, 240], [83, 56, 159]);
$sw = imagesx($srcImg);
$sh = imagesy($srcImg);
$box = (int) round(180 * 0.72);
$scale = min($box / $sw, $box / $sh);
$dw = max(1, (int) round($sw * $scale));
$dh = max(1, (int) round($sh * $scale));
imagecopyresampled($apple, $srcImg, (int) round((180 - $dw) / 2), (int) round((180 - $dh) / 2), 0, 0, $dw, $dh, $sw, $sh);
imagepng($apple, $outDir . '/apple-touch-icon.png', 9);
imagedestroy($apple);
echo "wrote {$outDir}/apple-touch-icon.png\n";

imagedestroy($srcImg);
echo "Done.\n";
