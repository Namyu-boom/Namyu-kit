<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=UTF-8');
if (!namyu_is_admin()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'message' => '권한이 없습니다.']);
    exit();
}
if (!namyu_verify_csrf()) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'message' => '요청이 만료되었습니다.']);
    exit();
}
$url = namyu_store_uploaded_image($_FILES['image'] ?? null);
if ($url === null) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => '100MB 이하의 PNG, JPEG, WebP, GIF 이미지를 선택해 주세요.']);
    exit();
}
$dimensions = namyu_image_dimensions($url);
echo json_encode(
    ['ok' => true, 'url' => $url, 'width' => $dimensions['width'] ?? null, 'height' => $dimensions['height'] ?? null],
    JSON_UNESCAPED_SLASHES,
);
exit();
