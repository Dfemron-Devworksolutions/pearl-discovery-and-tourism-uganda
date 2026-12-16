<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

$hashes = [];
$exts = ['php', 'css', 'js', 'html'];
$dir = new DirectoryIterator(__DIR__);

foreach ($dir as $fileinfo) {
    if ($fileinfo->isDot() || !$fileinfo->isFile()) continue;
    $ext = strtolower($fileinfo->getExtension());
    if (in_array($ext, $exts, true)) {
        $hashes[] = $fileinfo->getFilename() . ':' . $fileinfo->getMTime() . ':' . $fileinfo->getSize();
    }
}

sort($hashes);
echo json_encode([
    'version' => md5(implode('|', $hashes))
]);