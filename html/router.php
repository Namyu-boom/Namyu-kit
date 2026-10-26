<?php
declare(strict_types=1);

// Router for PHP's development server; Apache uses public/.htaccess instead.
$requestPath = str_replace('\\', '/', rawurldecode((string) (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/')));
if (str_contains($requestPath, "\0") || strtolower(basename($requestPath)) === 'globals.properties' || preg_match('#(?:^|/)\.[^/]*#', $requestPath)) {
    http_response_code(404);
    exit();
}
if (preg_match('/\.(?:ini|env|log|sql|bak|old|orig|swp)$|~$/i', $requestPath)) {
    http_response_code(404);
    exit();
}
if ($requestPath !== '/' && is_file(__DIR__ . $requestPath)) return false;
require __DIR__ . '/index.php';
