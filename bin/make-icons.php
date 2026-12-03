<?php
// Generate PWA icons (192/512, any + maskable) with GD: dark near-black
// base, violet→blue→teal gradient rounded square, white sparkle mark.
// Run: php bin/make-icons.php
declare(strict_types=1);
$dir = __DIR__ . '/../public/icons';
if (!is_dir($dir)) mkdir($dir, 0775, true);

function icon(int $size, bool $maskable, string $path): void {
    $img = imagecreatetruecolor($size, $size);
    imagealphablending($img, true);
    imagesavealpha($img, true);
    $bg = imagecolorallocate($img, 4, 6, 12);
    imagefilledrectangle($img, 0, 0, $size, $size, $bg);
    // Gradient rounded square.
    $pad = $maskable ? (int)($size * 0.12) : (int)($size * 0.06);
    $s = $size - 2 * $pad;
    $tmp = imagecreatetruecolor($s, $s);
    for ($y = 0; $y < $s; $y++) {
        $t = $y / max(1, $s - 1);
        $r = (int)(167 + (45 - 167) * $t);
        $g = (int)(139 + (212 - 139) * $t);
        $b = (int)(250 + (191 - 250) * $t);
        $c = imagecolorallocate($tmp, $r, $g, $b);
        imageline($tmp, 0, $y, $s, $y, $c);
    }
    imagecopy($img, $tmp, $pad, $pad, 0, 0, $s, $s);
    imagedestroy($tmp);
    // White sparkle: four-point star made of two rotated diamonds.
    $cx = $size / 2; $cy = $size / 2; $r = $size * 0.22;
    $white = imagecolorallocate($img, 255, 255, 255);
    imagefilledpolygon($img, [$cx, $cy - $r, $cx + $r * 0.28, $cy - $r * 0.28, $cx + $r, $cy, $cx + $r * 0.28, $cy + $r * 0.28, $cx, $cy + $r, $cx - $r * 0.28, $cy + $r * 0.28, $cx - $r, $cy, $cx - $r * 0.28, $cy - $r * 0.28], 8, $white);
    imagepng($img, $path);
    imagedestroy($img);
    echo "wrote $path\n";
}
icon(192, false, "$dir/icon-192.png");
icon(512, false, "$dir/icon-512.png");
icon(192, true, "$dir/icon-maskable-192.png");
icon(512, true, "$dir/icon-maskable-512.png");
