<?php
/**
 * Verze nasazení webu. deploy.sh zapisuje hash commitu do storage/version.txt.
 * Bez něj (vývoj) se verze počítá z časů změn souborů frontendu.
 */
declare(strict_types=1);

function app_version(): string
{
    static $version = null;
    if ($version !== null) {
        return $version;
    }
    // Vlastní pozadí z adminu je součástí verze → tablet se po nahrání sám v klidu načte znovu
    $bg = storage_path('backgrounds/background.jpg');
    $suffix = is_file($bg) ? '-b' . base_convert((string) filemtime($bg), 10, 36) : '';
    $file = storage_path('version.txt');
    if (is_file($file) && ($v = trim((string) file_get_contents($file))) !== '') {
        return $version = substr($v, 0, 40) . $suffix;
    }
    $public = APP_ROOT . '/public';
    $mtimes = '';
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($public . '/assets', FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $mtimes .= $f->getMTime();
    }
    $mtimes .= filemtime($public . '/index.php') . filemtime($public . '/sw.js');
    return $version = 'dev-' . substr(md5($mtimes), 0, 10) . $suffix;
}
