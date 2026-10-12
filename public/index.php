<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_set_cookie_params(['httponly'=>true,'secure'=>$isHttps,'samesite'=>'Lax','path'=>'/']);
session_start();
$styleNonce = base64_encode(random_bytes(18));
namyu_security_headers($styleNonce);
$site = namyu_site_config();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';

if ($path === '/home') { $pageKey='home'; require dirname(__DIR__).'/app/views/editable-public.php'; exit; }
if ($path === '/guide') { $pageKey='guide'; require dirname(__DIR__).'/app/views/editable-public.php'; exit; }
if ($path === '/admin') { require dirname(__DIR__).'/app/views/admin.php'; exit; }
if ($path === '/admin/pages') { require dirname(__DIR__).'/app/views/page-editor.php'; exit; }
if ($path === '/admin/upload') { require dirname(__DIR__).'/app/views/image-upload.php'; exit; }
if ($path === '/media') { require dirname(__DIR__).'/app/views/media.php'; exit; }
if ($path !== '/') { http_response_code(404); require dirname(__DIR__).'/app/views/not-found.php'; exit; }
$pageKey='intro'; require dirname(__DIR__).'/app/views/editable-public.php';
