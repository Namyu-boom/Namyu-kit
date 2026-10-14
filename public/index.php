<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/bootstrap.php';
$isHttps = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$sessionLifetime = 60 * 60 * 12;
ini_set('session.gc_maxlifetime', (string) $sessionLifetime);
session_set_cookie_params([
    'lifetime' => $sessionLifetime,
    'httponly' => true,
    'secure' => $isHttps,
    'samesite' => 'Lax',
    'path' => '/',
]);
session_start();
$styleNonce = base64_encode(random_bytes(18));
namyu_security_headers($styleNonce);
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';
if ($path === '/install') {
    $site = require dirname(__DIR__) . '/app/config/site.php';
    require dirname(__DIR__) . '/app/views/install.php';
    exit();
}
if (!namyu_db_configured()) {
    namyu_redirect('/install/');
}
try {
    namyu_migrate();
} catch (Throwable $error) {
    http_response_code(503);
    $databaseError = $error;
    $site = require dirname(__DIR__) . '/app/config/site.php';
    require dirname(__DIR__) . '/app/views/install.php';
    exit();
}
namyu_restore_remembered_login();
$site = namyu_site_config();

if ($path === '/api/chat/messages') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $apiUser = namyu_current_user();
    $apiRoom = max(0, (int) ($_GET['room'] ?? 0));
    if ($apiUser === null) {
        http_response_code(401);
        echo json_encode(['error' => '로그인이 필요합니다.']);
        exit();
    }
    if (namyu_chat_room($apiRoom, (int) $apiUser['id']) === null) {
        http_response_code(403);
        echo json_encode(['error' => '채팅방에 접근할 수 없습니다.']);
        exit();
    }
    $apiMessages = namyu_chat_messages($apiRoom);
    echo json_encode(['messages' => $apiMessages], JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit();
}

$commonLayerHtml = '';
$commonPageKey = !str_starts_with($path, '/admin') ? namyu_public_page_key_for_path($path, $site) : null;
if (
    !str_starts_with($path, '/admin') &&
    $path !== '/install' &&
    namyu_common_elements_enabled($site, $commonPageKey, $path)
) {
    $commonLayerHtml = (static function (array $site, string $styleNonce, ?string $pageKey, string $path): string {
        ob_start();
        require dirname(__DIR__) . '/app/views/common-layer.php';
        return (string) ob_get_clean();
    })($site, $styleNonce, $commonPageKey, $path);
}
ob_start(static function (string $html) use ($path, $styleNonce, $site, $commonLayerHtml, $commonPageKey): string {
    if (!str_contains($html, '</head>')) {
        return $html;
    }
    if (
        !str_starts_with($path, '/admin') &&
        $path !== '/install' &&
        !str_contains($html, 'class="custom-published-header')
    ) {
        $commonLayer = namyu_common_elements_enabled($site, $GLOBALS['pageKey'] ?? $commonPageKey, $path)
            ? $commonLayerHtml
            : '';
        $html = preg_replace('/<header class="published-header"[^>]*>[\s\S]*?<\/header>/', '', $html) ?? $html;
        $html =
            preg_replace_callback(
                '/<body\b[^>]*>/',
                static fn(array $match): string => $match[0] . $commonLayer,
                $html,
                1,
            ) ?? $html;
        $html = str_replace(
            '</head>',
            '<link rel="stylesheet" href="/assets/css/published-page.css?v=20261014-13"></head>',
            $html,
        );
    }
    if (
        in_array($path, ['/characters', '/admin/characters', '/admin/items', '/admin/explore'], true) ||
        str_starts_with($path, '/admin/boards/')
    ) {
        $html =
            preg_replace(
                '/<form\s+method="post"(?![^>]*enctype=)/',
                '<form method="post" enctype="multipart/form-data"',
                $html,
            ) ?? $html;
        $html =
            preg_replace_callback(
                '/<label([^>]*)>\s*이미지 경로\s*<input name="imagePath"([\s\S]*?)><\/label>/',
                static fn(array $match): string => '<input type="hidden" name="imagePath"' .
                    $match[2] .
                    '><label' .
                    $match[1] .
                    '>이미지 파일<input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif"><small>변경하지 않으면 기존 이미지가 유지됩니다.</small></label>',
                $html,
            ) ?? $html;
        $html =
            preg_replace_callback(
                '/<label([^>]*)>\s*대표 이미지 경로\s*<input name="thumbnailPath"([\s\S]*?)><\/label>/',
                static fn(array $match): string => '<input type="hidden" name="thumbnailPath"' .
                    $match[2] .
                    '><label' .
                    $match[1] .
                    '>대표 이미지 파일<input type="file" name="thumbnail" accept="image/png,image/jpeg,image/webp,image/gif"><small>변경하지 않으면 기존 이미지가 유지됩니다.</small></label>',
                $html,
            ) ?? $html;
        if (str_starts_with($path, '/admin/boards/')) {
            $html =
                preg_replace_callback(
                    '/(<select name="displayType">)([\s\S]*?)(<\/select>)/',
                    static fn(array $match): string => $match[1] .
                        $match[2] .
                        '<option value="calendar"' .
                        (($GLOBALS['board']['displayType'] ?? '') === 'calendar' ? ' selected' : '') .
                        '>캘린더 게시판</option>' .
                        $match[3],
                    $html,
                    1,
                ) ?? $html;
        }
    }
    if (str_starts_with($path, '/board/') || str_starts_with($path, '/admin/boards/')) {
        $html =
            preg_replace(
                '/<input\b(?=[^>]*type="file")(?=[^>]*name="thumbnail")[^>]*>/',
                '$0<small>추가 이미지 (최대 5장)</small><input type="file" name="images[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple>',
                $html,
                1,
            ) ?? $html;
    }
    if (str_starts_with($path, '/board/') && isset($GLOBALS['post']) && is_array($GLOBALS['post'])) {
        $images = namyu_post_images((int) ($GLOBALS['post']['id'] ?? 0));
        if ($images !== []) {
            $gallery = '<section class="board-post-images"><h2>추가 이미지</h2><div>';
            foreach ($images as $image) {
                $gallery .=
                    '<a href="' .
                    namyu_escape($image['imagePath'] ?? '') .
                    '" target="_blank" rel="noopener"><img src="' .
                    namyu_escape($image['imagePath'] ?? '') .
                    '" alt="게시글 첨부 이미지"></a>';
            }
            $gallery .= '</div></section>';
            $html = str_replace(
                '<footer class="board-post-actions">',
                $gallery . '<footer class="board-post-actions">',
                $html,
            );
        }
    }
    if (
        $path === '/admin/custom-pages' &&
        isset($_GET['manage']) &&
        isset($GLOBALS['customPages']) &&
        is_array($GLOBALS['customPages'])
    ) {
        $tools =
            '<section class="settings-form"><h2>페이지 복제·이름 변경</h2><p>기존 캔버스 구성은 복제하고, 새 주소는 독립적으로 관리합니다.</p>';
        foreach ($GLOBALS['customPages'] as $page) {
            if (($page['pageKey'] ?? '') !== (string) $_GET['manage']) {
                continue;
            }
            $key = namyu_escape($page['pageKey'] ?? '');
            $label = namyu_escape($page['label'] ?? '');
            $slug = namyu_escape($page['slug'] ?? '');
            $token = namyu_escape(namyu_csrf_token());
            $tools .=
                '<details><summary>' .
                $label .
                ' · /p/' .
                $slug .
                '</summary><form method="post" class="field-grid"><input type="hidden" name="csrf_token" value="' .
                $token .
                '"><input type="hidden" name="page_key" value="' .
                $key .
                '"><label>페이지 이름<input name="label" maxlength="100" required value="' .
                $label .
                '"></label><button name="action" value="rename" type="submit">이름·주소 저장</button><button name="action" value="duplicate" type="submit">이 구성으로 복제</button></form></details>';
        }
        $tools .= '</section>';
        $html = str_replace('</main>', $tools . '</main>', $html);
    }
    if ($path === '/mypage' && isset($GLOBALS['user']) && is_array($GLOBALS['user'])) {
        $token = namyu_escape(namyu_csrf_token());
        $withdraw =
            '<section class="settings-form danger-form"><div><h2>회원 탈퇴</h2><p>탈퇴하면 로그인은 즉시 종료됩니다. 게시글과 댓글은 작성자 정보 없이 유지됩니다.</p></div><form method="post" data-confirm="정말 탈퇴할까요? 이 작업은 되돌릴 수 없습니다."><input type="hidden" name="csrf_token" value="' .
            $token .
            '"><input type="hidden" name="action" value="withdraw"><label>현재 비밀번호<input type="password" name="current_password" required autocomplete="current-password"></label><label>확인 문구<input name="confirmation" required placeholder="회원 탈퇴"></label><button type="submit">회원 탈퇴</button></form></section>';
        $html = str_replace('</main>', $withdraw . '</main>', $html);
    }
    if ($path === '/admin/members' && isset($GLOBALS['selected']) && is_array($GLOBALS['selected'])) {
        $characters = is_array($GLOBALS['memberCharacters'] ?? null) ? $GLOBALS['memberCharacters'] : [];
        $cards =
            '<section class="member-character-summary"><h3>연결된 캐릭터 <span>' .
            count($characters) .
            '명</span></h3>';
        if ($characters === []) {
            $cards .= '<p>연결된 캐릭터가 없습니다.</p>';
        } else {
            foreach ($characters as $character) {
                $id = (int) ($character['id'] ?? 0);
                $image = namyu_escape($character['imagePath'] ?? '');
                $cards .=
                    '<a href="/admin/characters?edit=' .
                    $id .
                    '">' .
                    ($image !== '' ? '<img src="' . $image . '" alt="">' : '<b>NO IMAGE</b>') .
                    '<span><strong>' .
                    namyu_escape($character['name'] ?? '이름 없음') .
                    '</strong><small>' .
                    (namyu_growth_enabled() ? namyu_escape($character['growthStage'] ?? '') . ' · ' : '') .
                    namyu_escape($character['status'] ?? 'pending') .
                    '</small></span><em>관리</em></a>';
            }
        }
        $cards .= '</section>';
        $html = str_replace('</aside></div></main>', $cards . '</aside></div></main>', $html);
    }
    $links =
        '<link rel="stylesheet" href="/assets/css/image-upload-preview.css?v=20261014-1"><script src="/assets/js/image-upload-preview.js?v=20261014-1" defer></script>';
    if (str_contains($html, 'data-confirm=')) {
        $links .= '<script src="/assets/js/form-confirm.js?v=20261014-1" defer></script>';
    }
    if (str_contains($html, 'data-chat-messages') && !str_contains($html, '/assets/js/community-chat.js')) {
        $links .= '<script src="/assets/js/community-chat.js" defer></script>';
    }
    if ($path === '/admin/members') {
        $links .= '<link rel="stylesheet" href="/assets/css/admin-member-characters.css">';
    }
    if ($path === '/admin/pages') {
        $links .=
            '<link rel="stylesheet" href="/assets/css/page-editor-layout-fix.css"><link rel="stylesheet" href="/assets/css/page-editor-pan.css?v=20261014-4">';
    }
    if (str_starts_with($path, '/admin')) {
        $links .=
            '<link rel="stylesheet" href="/assets/css/admin-list-filter.css"><script src="/assets/js/admin-list-filter.js" defer></script>';
    }
    $html = str_replace(
        '</head>',
        '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Black+Han+Sans&amp;family=Gowun+Batang:wght@400;700&amp;family=Gowun+Dodum&amp;family=Jua&amp;family=Noto+Sans+KR:wght@400;500;600;700&amp;family=Noto+Serif+KR:wght@400;600;700&amp;display=swap"></head>',
        $html,
    );
    if (!str_starts_with($path, '/admin')) {
        $links .=
            '<link rel="stylesheet" href="/assets/css/mobile-common-menu.css?v=20261013-1"><script src="/assets/js/mobile-common-menu.js?v=20261013-1" defer></script><script src="/assets/js/common-layer-fit.js?v=20261014-13" defer></script>';
    }
    if (!str_starts_with($path, '/admin') && isset($GLOBALS['document']) && is_array($GLOBALS['document'])) {
        $seo = is_array($GLOBALS['document']['seo'] ?? null) ? $GLOBALS['document']['seo'] : [];
        $description = mb_substr(trim((string) ($seo['description'] ?? '')), 0, 160);
        if ($description !== '') {
            $links .= '<meta name="description" content="' . namyu_escape($description) . '">';
        }
        $mobile = $GLOBALS['document']['mobile'] ?? [];
        if (is_array($mobile) && ($mobile['enabled'] ?? false) === true) {
            $mobileHeight = max(400, (int) ($mobile['height'] ?? 1080));
            $links .=
                '<style nonce="' .
                namyu_escape($styleNonce) .
                '">@media(max-width:720px){.published-page{aspect-ratio:390/' .
                $mobileHeight .
                '}}</style>';
        }
    }
    if (str_starts_with($path, '/admin')) {
        $links .= '<link rel="stylesheet" href="/assets/css/admin-records.css?v=20261014-3">';
    }
    if (!str_contains($html, '/assets/css/feature.css')) {
        $links .= '<link rel="stylesheet" href="/assets/css/feature.css?v=20261013-1">';
    }
    if (str_starts_with($path, '/admin/boards/')) {
        $links .= '<script src="/assets/js/admin-board-calendar.js?v=20261013-1" defer></script>';
    }
    if (str_starts_with($path, '/admin') && !str_contains($html, '/assets/css/admin-unified.css')) {
        $links .= '<link rel="stylesheet" href="/assets/css/admin-unified.css?v=20261013-1">';
    }
    if (!str_starts_with($path, '/admin') && $path !== '/install') {
        $links .= '<link rel="stylesheet" href="/assets/css/community.css?v=20261014-13">';
    }
    if (str_starts_with($path, '/admin')) {
        $links .= '<link rel="stylesheet" href="/assets/css/cms-admin.css?v=20261014-13">';
    }
    $html = str_replace('<style>', '<style nonce="' . namyu_escape($styleNonce) . '">', $html);
    return $links === '' ? $html : str_replace('</head>', $links . '</head>', $html);
});

if (str_starts_with($path, '/admin') && $path !== '/admin/upload' && namyu_is_admin()) {
    $adminNav = namyu_admin_global_nav_html($path);
    $adminSideNav = namyu_admin_side_nav_html($path);
    ob_start(static function (string $html) use ($adminNav, $adminSideNav): string {
        if (!str_contains($html, '</head>')) {
            return $html;
        }
        $html = str_replace(
            '</head>',
            '<link rel="stylesheet" href="/assets/css/admin-global-nav.css?v=20261014-1"><script src="/assets/js/admin-global-nav.js?v=20261014-1" defer></script></head>',
            $html,
        );
        $html = preg_replace('/(<aside[^>]*>.*?)(<nav[^>]*>.*?<\/nav>)/s', '$1' . $adminSideNav, $html, 1) ?? $html;
        return preg_replace('/<body([^>]*)>/', '<body$1>' . $adminNav, $html, 1) ?? $html;
    });
}

if (preg_match('#^/preview/template/([a-z0-9-]+)$#', $path, $previewMatch) === 1) {
    if (!namyu_is_admin()) {
        http_response_code(403);
        exit();
    }
    $pageKey = $previewMatch[1];
    $meta = namyu_editable_pages()[$pageKey] ?? null;
    if (is_array($meta) && in_array($meta['kind'] ?? 'template', ['template', 'menu-template'], true)) {
        require dirname(__DIR__) . '/app/views/editable-public.php';
        exit();
    }
}
$nativeAction =
    $_SERVER['REQUEST_METHOD'] === 'POST' ||
    !empty($_GET['id']) ||
    !empty($_GET['edit']) ||
    !empty($_GET['mode']) ||
    !empty($_GET['doc']) ||
    !empty($_GET['room']) ||
    !empty($_GET['legacy']);
$calendarRoute =
    preg_match('#^/board/([a-z0-9-]+)$#', $path, $calendarMatch) === 1 ? namyu_board_by_slug($calendarMatch[1]) : null;
$menuTemplateKey =
    $nativeAction || ($calendarRoute['displayType'] ?? '') === 'calendar'
        ? null
        : namyu_menu_template_for_path($path, $site);
if ($menuTemplateKey !== null && isset(namyu_editable_pages()[$menuTemplateKey])) {
    $pageKey = $menuTemplateKey;
    require dirname(__DIR__) . '/app/views/editable-public.php';
    exit();
}
if ($path === '/home') {
    $pageKey = 'home';
    require dirname(__DIR__) . '/app/views/editable-public.php';
    exit();
}
if ($path === '/guide') {
    $pageKey = 'guide';
    require dirname(__DIR__) . '/app/views/editable-public.php';
    exit();
}
if ($path === '/board/notice' && isset($_GET['legacy'])) {
    $_GET['id'] = max(0, (int) $_GET['legacy']);
    require dirname(__DIR__) . '/app/views/notices.php';
    exit();
}
if (preg_match('#^/board/([a-z0-9][a-z0-9-]{1,78})$#', $path, $boardMatch) === 1) {
    $boardSlug = $boardMatch[1];
    $routeBoard = namyu_board_by_slug($boardSlug);
    if (
        is_array($routeBoard) &&
        ($routeBoard['displayType'] ?? '') === 'calendar' &&
        empty($_GET['id']) &&
        empty($_GET['edit']) &&
        empty($_GET['mode'])
    ) {
        require dirname(__DIR__) . '/app/views/board-calendar.php';
        exit();
    }
    require dirname(__DIR__) . '/app/views/board.php';
    exit();
}
if ($path === '/login') {
    require dirname(__DIR__) . '/app/views/login.php';
    exit();
}
if ($path === '/register') {
    require dirname(__DIR__) . '/app/views/register.php';
    exit();
}
if ($path === '/mypage') {
    require dirname(__DIR__) . '/app/views/mypage.php';
    exit();
}
if (preg_match('#^/member/([1-9][0-9]*)$#', $path, $memberMatch) === 1) {
    $memberId = (int) $memberMatch[1];
    require dirname(__DIR__) . '/app/views/member-profile.php';
    exit();
}
if ($path === '/characters') {
    require dirname(__DIR__) . '/app/views/characters.php';
    exit();
}
if ($path === '/world') {
    require dirname(__DIR__) . '/app/views/world.php';
    exit();
}
if ($path === '/myroom') {
    require dirname(__DIR__) . '/app/views/myroom.php';
    exit();
}
if ($path === '/inventory') {
    require dirname(__DIR__) . '/app/views/inventory.php';
    exit();
}
if ($path === '/shop') {
    require dirname(__DIR__) . '/app/views/shop.php';
    exit();
}
if ($path === '/explore') {
    require dirname(__DIR__) . '/app/views/explore.php';
    exit();
}
if ($path === '/fishing') {
    require dirname(__DIR__) . '/app/views/fishing.php';
    exit();
}
if ($path === '/chat') {
    require dirname(__DIR__) . '/app/views/chat.php';
    exit();
}
if (
    array_key_exists($path, [
        '/characters' => true,
        '/world' => true,
        '/explore' => true,
        '/fishing' => true,
        '/inventory' => true,
        '/shop' => true,
        '/chat' => true,
        '/mypage' => true,
    ])
) {
    require dirname(__DIR__) . '/app/views/feature.php';
    exit();
}
if ($path === '/admin') {
    require dirname(__DIR__) . '/app/views/admin.php';
    exit();
}
// 공통 표시 요소는 별도 설정 폼이 아니라 1920×1080 공통 캔버스에서 편집한다.
if ($path === '/admin/header') {
    namyu_redirect('/admin/pages/?page=common-header');
}
if ($path === '/admin/menus') {
    require dirname(__DIR__) . '/app/views/admin-menus.php';
    exit();
}
if ($path === '/admin/boards') {
    require dirname(__DIR__) . '/app/views/admin-boards.php';
    exit();
}
if ($path === '/admin/members') {
    require dirname(__DIR__) . '/app/views/admin-members-v2.php';
    exit();
}
if ($path === '/admin/characters') {
    require dirname(__DIR__) . '/app/views/admin-characters.php';
    exit();
}
if ($path === '/admin/world') {
    require dirname(__DIR__) . '/app/views/admin-world.php';
    exit();
}
if ($path === '/admin/item-categories') {
    require dirname(__DIR__) . '/app/views/admin-item-categories.php';
    exit();
}
if ($path === '/admin/rooms') {
    require dirname(__DIR__) . '/app/views/admin-rooms.php';
    exit();
}
if ($path === '/admin/character-fields') {
    require dirname(__DIR__) . '/app/views/admin-character-fields.php';
    exit();
}
if ($path === '/admin/common-elements') {
    require dirname(__DIR__) . '/app/views/admin-common-elements.php';
    exit();
}
if ($path === '/admin/items') {
    require dirname(__DIR__) . '/app/views/admin-items-v2.php';
    exit();
}
if ($path === '/admin/explore') {
    require dirname(__DIR__) . '/app/views/admin-explore.php';
    exit();
}
if ($path === '/admin/fishing') {
    require dirname(__DIR__) . '/app/views/admin-fishing-v2.php';
    exit();
}
if ($path === '/admin/chat') {
    require dirname(__DIR__) . '/app/views/admin-chat.php';
    exit();
}
if ($path === '/admin/status') {
    require dirname(__DIR__) . '/app/views/admin-status.php';
    exit();
}
if ($path === '/admin/backup') {
    require dirname(__DIR__) . '/app/views/admin-backup.php';
    exit();
}
if (preg_match('#^/admin/boards/([1-9][0-9]*)$#', $path, $boardAdminMatch) === 1) {
    $boardAdminId = (int) $boardAdminMatch[1];
    require dirname(__DIR__) . '/app/views/admin-board.php';
    exit();
}
if ($path === '/admin/templates') {
    require dirname(__DIR__) . '/app/views/admin-templates.php';
    exit();
}
if ($path === '/admin/page-revisions') {
    require dirname(__DIR__) . '/app/views/admin-page-revisions.php';
    exit();
}
if ($path === '/admin/custom-pages') {
    require dirname(__DIR__) . '/app/views/admin-custom-pages.php';
    exit();
}
if ($path === '/admin/notices') {
    require dirname(__DIR__) . '/app/views/admin-notices.php';
    exit();
}
if ($path === '/admin/pages') {
    require dirname(__DIR__) . '/app/views/page-editor.php';
    exit();
}
if ($path === '/admin/upload') {
    require dirname(__DIR__) . '/app/views/image-upload.php';
    exit();
}
if ($path === '/media') {
    require dirname(__DIR__) . '/app/views/media.php';
    exit();
}
if (preg_match('#^/p/([a-z0-9][a-z0-9-]{1,78})$#', $path, $customMatch) === 1) {
    $pageKey = 'custom-' . $customMatch[1];
    if (array_key_exists($pageKey, namyu_editable_pages())) {
        require dirname(__DIR__) . '/app/views/editable-public.php';
        exit();
    }
}
if ($path !== '/') {
    http_response_code(404);
    require dirname(__DIR__) . '/app/views/not-found.php';
    exit();
}
$pageKey = 'intro';
require dirname(__DIR__) . '/app/views/editable-public.php';
