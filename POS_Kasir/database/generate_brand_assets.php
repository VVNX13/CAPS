<?php

/**
 * Builds every logo asset the app uses from the single source artwork.
 *
 * Run with:  php database/generate_brand_assets.php
 *
 * Source:  resources/brand/taman-cafe-logo.jpg  (emblem + wordmark on a cream background)
 * Output:
 *   public/assets/images/brand/logo-mark.png   emblem only, transparent  (headers, avatars)
 *   public/assets/images/brand/logo-full.png   emblem + wordmark, transparent (login, QR stand)
 *   public/assets/icons/icon-192.png           PWA / apple-touch icon
 *   public/assets/icons/icon-512.png           PWA icon
 *   public/assets/icons/icon-maskable-512.png  PWA maskable icon (emblem inside the safe zone)
 *   public/favicon.ico                         16/32/48 px
 *
 * Replace the source file and re-run to rebrand; nothing else needs editing.
 */

$root = dirname(__DIR__);
$source = $root.'/resources/brand/taman-cafe-logo.jpg';
$brandDir = $root.'/public/assets/images/brand';
$iconDir = $root.'/public/assets/icons';

// Matches --bg-main in style.css, so icons sit on the same cream as the app.
const CREAM = [247, 245, 239];

foreach ([$brandDir, $iconDir] as $dir) {
    if (! is_dir($dir)) {
        mkdir($dir, 0755, true);
    }
}

$image = imagecreatefromjpeg($source) ?: exit("Cannot read {$source}\n");
$width = imagesx($image);
$height = imagesy($image);

$background = sampleBackground($image, $width, $height);

// Rows that carry ink, so the emblem and the wordmark can be told apart by the gap between them.
$rows = [];
for ($y = 0; $y < $height; $y += 2) {
    $ink = 0;
    for ($x = 0; $x < $width; $x += 2) {
        if (inkStrength(imagecolorat($image, $x, $y), $background) > 40) {
            $ink++;
        }
    }
    $rows[$y] = $ink > 1;
}

$blocks = inkBlocks($rows, 24);
if (count($blocks) < 2) {
    exit("Could not find the emblem and the wordmark in the source.\n");
}

$emblemBox = boundingBox($image, $background, $blocks[0][0], $blocks[0][1]);
$fullBox = boundingBox($image, $background, $blocks[0][0], $blocks[count($blocks) - 1][1]);

$emblem = keyOut($image, pad($emblemBox, 12, $width, $height), $background);
$full = keyOut($image, pad($fullBox, 24, $width, $height), $background);

savePng(fitTransparent($emblem, 256), $brandDir.'/logo-mark.png');
savePng(fitTransparent($full, 640), $brandDir.'/logo-full.png');

savePng(onCream($emblem, 192, 0.80), $iconDir.'/icon-192.png');
savePng(onCream($emblem, 512, 0.80), $iconDir.'/icon-512.png');
// Maskable icons may be cropped to a circle: keep the art inside the central 80% safe zone.
savePng(onCream($emblem, 512, 0.62), $iconDir.'/icon-maskable-512.png');

writeIco([fitTransparent($emblem, 16), fitTransparent($emblem, 32), fitTransparent($emblem, 48)], $root.'/public/favicon.ico');

echo "Brand assets written.\n";

/* ------------------------------------------------------------------ */

function sampleBackground($image, int $width, int $height): array
{
    $sum = [0, 0, 0];
    $points = [[8, 8], [$width - 9, 8], [8, $height - 9], [$width - 9, $height - 9]];
    foreach ($points as [$x, $y]) {
        $rgb = imagecolorat($image, $x, $y);
        $sum[0] += ($rgb >> 16) & 0xFF;
        $sum[1] += ($rgb >> 8) & 0xFF;
        $sum[2] += $rgb & 0xFF;
    }

    return array_map(fn ($v) => (int) round($v / count($points)), $sum);
}

/** How far a pixel is from the background colour, 0-255. */
function inkStrength(int $rgb, array $bg): int
{
    return max(
        abs((($rgb >> 16) & 0xFF) - $bg[0]),
        abs((($rgb >> 8) & 0xFF) - $bg[1]),
        abs(($rgb & 0xFF) - $bg[2])
    );
}

/** Consecutive inked row ranges, split wherever at least $gap blank rows occur. */
function inkBlocks(array $rows, int $gap): array
{
    $blocks = [];
    $start = null;
    $lastInk = null;
    foreach ($rows as $y => $inked) {
        if (! $inked) {
            continue;
        }
        if ($start === null) {
            $start = $y;
        } elseif ($y - $lastInk > $gap) {
            $blocks[] = [$start, $lastInk];
            $start = $y;
        }
        $lastInk = $y;
    }
    if ($start !== null) {
        $blocks[] = [$start, $lastInk];
    }

    return $blocks;
}

function boundingBox($image, array $bg, int $top, int $bottom): array
{
    $minX = PHP_INT_MAX;
    $maxX = 0;
    for ($y = $top; $y <= $bottom; $y++) {
        for ($x = 0; $x < imagesx($image); $x++) {
            if (inkStrength(imagecolorat($image, $x, $y), $bg) > 40) {
                $minX = min($minX, $x);
                $maxX = max($maxX, $x);
            }
        }
    }

    return [$minX, $top, $maxX, $bottom];
}

function pad(array $box, int $by, int $width, int $height): array
{
    return [max(0, $box[0] - $by), max(0, $box[1] - $by), min($width - 1, $box[2] + $by), min($height - 1, $box[3] + $by)];
}

/** Crop a region and turn the cream background transparent, keeping anti-aliased edges. */
function keyOut($image, array $box, array $bg)
{
    [$x0, $y0, $x1, $y1] = $box;
    $w = $x1 - $x0 + 1;
    $h = $y1 - $y0 + 1;

    $out = imagecreatetruecolor($w, $h);
    imagealphablending($out, false);
    imagesavealpha($out, true);

    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $rgb = imagecolorat($image, $x0 + $x, $y0 + $y);
            $c = [($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF];
            // Ignore JPEG noise in the background, then ramp to fully opaque.
            $a = min(1.0, max(0.0, (inkStrength($rgb, $bg) - 12) / 70));
            if ($a <= 0) {
                imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, 0, 0, 0, 127));
                continue;
            }
            // Un-blend the background so edges do not keep a light fringe.
            $px = array_map(fn ($i) => (int) max(0, min(255, round(($c[$i] - $bg[$i] * (1 - $a)) / $a))), [0, 1, 2]);
            imagesetpixel($out, $x, $y, imagecolorallocatealpha($out, $px[0], $px[1], $px[2], (int) round(127 * (1 - $a))));
        }
    }

    return $out;
}

/** Scale to fit a square (or a width, for wide art) on a transparent canvas. */
function fitTransparent($src, int $size)
{
    $sw = imagesx($src);
    $sh = imagesy($src);
    $wide = $sw > $sh * 1.2;
    $scale = $wide ? $size / $sw : $size / max($sw, $sh);
    $w = max(1, (int) round($sw * $scale));
    $h = max(1, (int) round($sh * $scale));
    $cw = $wide ? $w : $size;
    $ch = $wide ? $h : $size;

    $out = imagecreatetruecolor($cw, $ch);
    imagealphablending($out, false);
    imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    imagecopyresampled($out, $src, (int) (($cw - $w) / 2), (int) (($ch - $h) / 2), 0, 0, $w, $h, $sw, $sh);

    return $out;
}

/** Emblem centred on an opaque cream square, filling $fill of its width/height. */
function onCream($src, int $size, float $fill)
{
    $out = imagecreatetruecolor($size, $size);
    imagefill($out, 0, 0, imagecolorallocate($out, CREAM[0], CREAM[1], CREAM[2]));
    imagealphablending($out, true);

    $sw = imagesx($src);
    $sh = imagesy($src);
    $scale = ($size * $fill) / max($sw, $sh);
    $w = (int) round($sw * $scale);
    $h = (int) round($sh * $scale);
    imagecopyresampled($out, $src, (int) (($size - $w) / 2), (int) (($size - $h) / 2), 0, 0, $w, $h, $sw, $sh);

    return $out;
}

function savePng($image, string $path): void
{
    imagepng($image, $path, 9);
    echo '  '.str_replace(dirname(__DIR__).'/', '', $path).' ('.round(filesize($path) / 1024, 1)." KB)\n";
}

/** Write a .ico whose entries are embedded PNGs (supported by every current browser). */
function writeIco(array $images, string $path): void
{
    $pngs = [];
    foreach ($images as $img) {
        ob_start();
        imagepng($img, null, 9);
        $pngs[] = [imagesx($img), ob_get_clean()];
    }

    $header = pack('vvv', 0, 1, count($pngs));
    $offset = 6 + 16 * count($pngs);
    $entries = '';
    $data = '';
    foreach ($pngs as [$size, $png]) {
        $entries .= pack('CCCCvvVV', $size % 256, $size % 256, 0, 0, 1, 32, strlen($png), $offset);
        $data .= $png;
        $offset += strlen($png);
    }

    file_put_contents($path, $header.$entries.$data);
    echo '  '.str_replace(dirname(__DIR__).'/', '', $path).' ('.round(filesize($path) / 1024, 1)." KB)\n";
}
