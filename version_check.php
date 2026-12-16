<?php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');
header('Expires: 0');

$hashes = [];
$exts = ['php', 'css', 'js', 'html'];
foreach (new DirectoryIterator(__DIR__) as $f) {
    if ($f->isDot() || !$f->isFile()) continue;
    if (in_array(strtolower($f->getExtension()), $exts, true)) {
        $hashes[] = $f->getFilename() . ':' . md5_file($f->getPathname());
    }
}
sort($hashes);
echo json_encode(['version' => md5(implode('|', $hashes))]);