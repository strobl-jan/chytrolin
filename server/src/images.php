<?php
/**
 * Zmenšování obrázků přes GD (otočení podle EXIF, uložení jako JPEG).
 * HEIC GD neumí (rodinné fotky z OneDrivu zmenšuje OneDrive, viz photos.php).
 */
declare(strict_types=1);

/** Zmenší obrázek tak, aby se vešel do $maxW × $maxH. Vrací null, nebo chybovou hlášku. */
function image_save_resized(string $src, string $dest, int $maxW, int $maxH, int $quality = 82): ?string
{
    if (!function_exists('imagecreatefromjpeg')) {
        return 'Na serveru chybí rozšíření PHP GD.';
    }
    $info = @getimagesize($src);
    if (!$info) {
        return 'Soubor není obrázek (podporováno JPG, PNG, WebP).';
    }
    $img = match ($info[2]) {
        IMAGETYPE_JPEG => @imagecreatefromjpeg($src),
        IMAGETYPE_PNG  => @imagecreatefrompng($src),
        IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($src) : false,
        default        => false,
    };
    if (!$img) {
        return 'Tento formát obrázku neumím zpracovat (podporováno JPG, PNG, WebP).';
    }

    if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
        $exif = @exif_read_data($src);
        $img = match ((int) ($exif['Orientation'] ?? 1)) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => $img,
        };
    }

    $w = imagesx($img);
    $h = imagesy($img);
    $scale = min(1, $maxW / $w, $maxH / $h);
    $nw = max(1, (int) round($w * $scale));
    $nh = max(1, (int) round($h * $scale));
    $out = imagecreatetruecolor($nw, $nh);
    imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255)); // průhlednost PNG → bílá
    imagecopyresampled($out, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);

    $ok = imagejpeg($out, $dest, $quality);
    imagedestroy($img);
    imagedestroy($out);
    return $ok ? null : 'Obrázek se nepodařilo uložit.';
}
