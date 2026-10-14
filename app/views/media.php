<?php
declare(strict_types=1);
$file = is_string($_GET['file'] ?? null) ? $_GET['file'] : '';
$path = namyu_media_path($file);
if ($path === null || !is_file($path)) {
    http_response_code(404);
    exit();
}
$mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
$allowed = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];
if (!in_array($mime, $allowed, true)) {
    http_response_code(404);
    exit();
}
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=31536000, immutable');
header('X-Content-Type-Options: nosniff');
header('Content-Disposition: inline; filename="' . $file . '"');
readfile($path);
exit();
