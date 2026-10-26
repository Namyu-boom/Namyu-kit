<?php

declare(strict_types=1);

require dirname(__DIR__) . "/app/bootstrap.php";
$postLimit = ini_parse_quantity((string) ini_get('post_max_size'));
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && $postLimit > 0 && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > $postLimit) {
    http_response_code(413);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['ok'=>false,'error'=>'요청 크기가 서버 업로드 한도를 초과했습니다. 파일 크기를 줄이거나 서버 PHP 설정을 확인해 주세요.'], JSON_UNESCAPED_UNICODE);
    exit();
}
if ((parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/') === '/code-frame') namyu_serve_code_frame();
$isHttps = namyu_is_https();
$sessionLifetime = 60 * 60 * 12;
ini_set("session.gc_maxlifetime", (string) $sessionLifetime);
ini_set('session.use_strict_mode', '1');
ini_set('session.use_only_cookies', '1');
session_set_cookie_params([
    "lifetime" => $sessionLifetime,
    "httponly" => true,
    "secure" => $isHttps,
    "samesite" => "Lax",
    "path" => "/",
]);
session_start();
$styleNonce = base64_encode(random_bytes(18));
namyu_security_headers($styleNonce);
$path = parse_url($_SERVER["REQUEST_URI"] ?? "/", PHP_URL_PATH) ?: "/";
$path = rtrim($path, "/") ?: "/";
if (namyu_is_restore_locked() && $path !== '/admin/backup') {
    http_response_code(503);header('Retry-After: 60');header('Cache-Control: no-store');exit('백업을 복원하고 있습니다. 잠시 후 다시 접속해 주세요.');
}
if ($path === "/install") {
    $site = require dirname(__DIR__) . "/app/config/site.php";
    require dirname(__DIR__) . "/app/views/account/install.php";
    exit();
}
if (!namyu_db_configured()) {
    namyu_redirect("/install/");
}
try {
    namyu_migrate();
} catch (Throwable $error) {
    http_response_code(503);
    $databaseError = $error;
    $site = require dirname(__DIR__) . "/app/config/site.php";
    require dirname(__DIR__) . "/app/views/account/install.php";
    exit();
}
namyu_restore_remembered_login();
$site = namyu_site_config();
if ($path === '/bgm-player') {
    namyu_security_headers($styleNonce, true);
    header('Cache-Control: private, no-store');
    require dirname(__DIR__) . '/app/views/site/bgm-player.php';
    exit();
}
if (in_array($path, ["/forgot-password", "/reset-password"], true)) {
    require dirname(__DIR__) . "/app/views/account/password-reset.php";
    exit();
}
if ($path === "/download") {
    namyu_download_attachment(max(0, (int) ($_GET["id"] ?? 0)));
}

if ($path === "/characters/primary") {
    $primaryUser = namyu_current_user();
    if ($_SERVER["REQUEST_METHOD"] !== "POST" || $primaryUser === null || !namyu_verify_csrf()) {
        http_response_code(403);
        exit("요청 권한을 확인해 주세요.");
    }
    try {
        namyu_set_primary_character((int) $primaryUser["id"], (int) ($_POST["character_id"] ?? 0));
    } catch (RuntimeException) {
    }
    namyu_redirect((string) ($_POST["return"] ?? "/mypage"));
}

if ($path === "/api/markdown/preview") {
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    if ($_SERVER["REQUEST_METHOD"] !== "POST" || namyu_current_user() === null || !namyu_verify_csrf()) {
        http_response_code(403);
        echo json_encode(["error" => "요청 권한을 확인해 주세요."]);
        exit();
    }
    echo json_encode(["html" => namyu_markdown((string) ($_POST["content"] ?? ""))], JSON_UNESCAPED_UNICODE);
    exit();
}

if ($path === "/api/chat/messages") {
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    $apiUser = namyu_current_user();
    $apiRoom = max(0, (int) ($_GET["room"] ?? 0));
    if ($apiUser === null) {
        http_response_code(401);
        echo json_encode(["error" => "로그인이 필요합니다."]);
        exit();
    }
    if (namyu_chat_room($apiRoom, (int) $apiUser["id"]) === null) {
        http_response_code(403);
        echo json_encode(["error" => "채팅방에 접근할 수 없습니다."]);
        exit();
    }
    if ($_SERVER["REQUEST_METHOD"] === "POST") {
        if (!namyu_verify_csrf()) {
            http_response_code(403);
            echo json_encode(["error" => "요청이 만료되었습니다."]);
            exit();
        }
        if (($_POST["action"] ?? "") === "read") {
            $readId = max(0, (int) ($_POST["message_id"] ?? 0));
            $visibleIds = array_column(namyu_chat_messages($apiRoom), "id");
            if (in_array($readId, $visibleIds)) {
                namyu_mark_chat_read($apiRoom, (int) $apiUser["id"], $readId);
            }
            echo json_encode(["ok" => true]);
            exit();
        }
        if (
            namyu_send_chat_message($apiRoom, (int) $apiUser["id"], (string) ($_POST["body"] ?? "")) === null
        ) {
            http_response_code(422);
            echo json_encode(["error" => "메시지를 전송하지 못했습니다. 차단 상태와 내용을 확인해 주세요."]);
            exit();
        }
    }
    namyu_touch_presence((int) $apiUser["id"], "chat:" . $apiRoom);
    $apiMessages = namyu_chat_messages($apiRoom, false, max(0, (int) ($_GET["before"] ?? 0)));
    $apiOnline = namyu_online_characters("chat:" . $apiRoom);
    echo json_encode(
        [
            "messages" => array_map(
                static fn(array $m): array => [
                    "id" => (int) $m["id"],
                    "userId" => (int) ($m["userId"] ?? 0),
                    "name" => (string) ($m["characterName"] ?: ($m["authorName"] ?: "알 수 없음")),
                    "image" => (string) ($m["characterImage"] ?? ""),
                    "body" => (string) $m["body"],
                    "time" => substr((string) $m["createdAt"], 11, 5),
                ],
                $apiMessages,
            ),
            "online" => array_map(
                static fn(array $o): array => [
                    "name" => (string) ($o["characterName"] ?: '캐릭터 미등록'),
                    "image" => (string) ($o["characterImage"] ?? ""),
                ],
                $apiOnline,
            ),
        ],
        JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE,
    );
    exit();
}

$commonLayerHtml = "";
$commonPageKey = !str_starts_with($path, "/admin") ? namyu_public_page_key_for_path($path, $site) : null;
if (
    !str_starts_with($path, "/admin") &&
    $path !== "/install" &&
    namyu_common_elements_enabled($site, $commonPageKey, $path)
) {
    $commonLayerHtml = (static function (
        array $site,
        string $styleNonce,
        ?string $pageKey,
        string $path,
    ): string {
        ob_start();
        require dirname(__DIR__) . "/app/views/page/common-layer.php";
        return (string) ob_get_clean();
    })($site, $styleNonce, $commonPageKey, $path);
}
$commonFooterHtml = "";
if (!str_starts_with($path, "/admin") && !str_starts_with($path, "/preview") && $path !== "/install") {
    $commonFooterHtml = (static function () use ($site, $styleNonce, $path, $commonPageKey): string {
        $pageKey = $commonPageKey;
        ob_start();
        require dirname(__DIR__) . "/app/views/page/common-footer.php";
        return (string) ob_get_clean();
    })();
}
ob_start(static function (string $html) use (
    $path,
    $styleNonce,
    $site,
    $commonLayerHtml,
    $commonPageKey,
    $commonFooterHtml,
): string {
    foreach (headers_list() as $responseHeader) {
        if (stripos($responseHeader, 'Content-Type: application/zip') === 0) return $html;
    }
    if (!str_contains($html, "</head>")) {
        return $html;
    }
    $bgmId = namyu_youtube_id((string) ($site['bgmUrl'] ?? ''));
    if ($bgmId !== null && !str_starts_with($path, '/admin') && !str_starts_with($path, '/preview')) {
        $html = str_replace('</head>', '<link rel="stylesheet" href="/assets/css/core/bgm.css"><script src="/assets/js/common/bgm.js" defer></script></head>', $html);
        $html = str_replace('</body>', '<button type="button" class="bgm-launch" id="bgm-launch">BGM 켜기</button></body>', $html);
    }
    if (!str_contains($html, '/assets/vendor/jquery/jquery-4.0.0.min.js')) {
        $html = str_replace('<head>', '<head><script src="/assets/vendor/jquery/jquery-4.0.0.min.js"></script>', $html);
    }
    if (
        !str_starts_with($path, "/admin") &&
        !str_starts_with($path, "/preview") &&
        $path !== "/install" &&
        str_contains($html, "</body>")
    ) {
        $html = str_replace("</body>", $commonFooterHtml . "</body>", $html);
    }
    if (
        !str_starts_with($path, "/admin") &&
        $path !== "/install" &&
        !str_contains($html, 'class="custom-published-header')
    ) {
        $commonLayer = namyu_common_elements_enabled($site, $GLOBALS["pageKey"] ?? $commonPageKey, $path)
            ? $commonLayerHtml
            : "";
        $html =
            preg_replace('/<header class="published-header"[^>]*>[\s\S]*?<\/header>/', "", $html) ?? $html;
        $html =
            preg_replace_callback(
                "/<body\b[^>]*>/",
                static fn(array $match): string => $match[0] . $commonLayer,
                $html,
                1,
            ) ?? $html;
        $html = str_replace(
            "</head>",
            '<link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8"></head>',
            $html,
        );
    }
    if (
        in_array($path, ["/characters", "/admin/characters", "/admin/items", "/admin/explore"], true) ||
        str_starts_with($path, "/admin/boards/")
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
                    "><label" .
                    $match[1] .
                    '>이미지 파일<input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif"><small>변경하지 않으면 기존 이미지가 유지됩니다.</small></label>',
                $html,
            ) ?? $html;
        $html =
            preg_replace_callback(
                '/<label([^>]*)>\s*대표 이미지 경로\s*<input name="thumbnailPath"([\s\S]*?)><\/label>/',
                static fn(array $match): string => '<input type="hidden" name="thumbnailPath"' .
                    $match[2] .
                    "><label" .
                    $match[1] .
                    '>대표 이미지 파일<input type="file" name="thumbnail" accept="image/png,image/jpeg,image/webp,image/gif"><small>변경하지 않으면 기존 이미지가 유지됩니다.</small></label>',
                $html,
            ) ?? $html;
        if (str_starts_with($path, "/admin/boards/")) {
            $html =
                preg_replace_callback(
                    '/(<select name="displayType">)([\s\S]*?)(<\/select>)/',
                    static fn(array $match): string => $match[1] .
                        $match[2] .
                        '<option value="calendar"' .
                        (($GLOBALS["board"]["displayType"] ?? "") === "calendar" ? " selected" : "") .
                        ">캘린더 게시판</option>" .
                        $match[3],
                    $html,
                    1,
                ) ?? $html;
        }
    }
    if (str_starts_with($path, "/board/") || str_starts_with($path, "/admin/boards/")) {
        $html =
            preg_replace(
                '/<input\b(?=[^>]*type="file")(?=[^>]*name="thumbnail")[^>]*>/',
                '$0<small>추가 이미지 (여러 장)</small><input type="file" name="images[]" accept="image/png,image/jpeg,image/webp,image/gif" multiple>',
                $html,
                1,
            ) ?? $html;
    }
    if (str_starts_with($path, "/board/") && isset($GLOBALS["post"]) && is_array($GLOBALS["post"])) {
        $images = namyu_post_images((int) ($GLOBALS["post"]["id"] ?? 0));
        if ($images !== []) {
            $gallery = '<section class="board-post-images"><h2>추가 이미지</h2><div>';
            foreach ($images as $image) {
                $gallery .=
                    '<a href="' .
                    namyu_escape($image["imagePath"] ?? "") .
                    '" target="_blank" rel="noopener"><img src="' .
                    namyu_escape($image["imagePath"] ?? "") .
                    '" alt="게시글 첨부 이미지"></a>';
            }
            $gallery .= "</div></section>";
            $html = str_replace(
                '<footer class="board-post-actions">',
                $gallery . '<footer class="board-post-actions">',
                $html,
            );
        }
    }
    if (
        $path === "/admin/custom-pages" &&
        isset($_GET["manage"]) &&
        isset($GLOBALS["customPages"]) &&
        is_array($GLOBALS["customPages"])
    ) {
        $tools =
            '<section class="settings-form"><h2>페이지 복제·이름 변경</h2><p>기존 캔버스 구성은 복제하고, 새 주소는 독립적으로 관리합니다.</p>';
        foreach ($GLOBALS["customPages"] as $page) {
            if (($page["pageKey"] ?? "") !== (string) $_GET["manage"]) {
                continue;
            }
            $key = namyu_escape($page["pageKey"] ?? "");
            $label = namyu_escape($page["label"] ?? "");
            $slug = namyu_escape($page["slug"] ?? "");
            $token = namyu_escape(namyu_csrf_token());
            $tools .=
                "<details><summary>" .
                $label .
                " · /p/" .
                $slug .
                '</summary><form method="post" class="field-grid"><input type="hidden" name="csrf_token" value="' .
                $token .
                '"><input type="hidden" name="page_key" value="' .
                $key .
                '"><label>페이지 이름<input name="label" maxlength="100" required value="' .
                $label .
                '"></label><button name="action" value="rename" type="submit">이름·주소 저장</button><button name="action" value="duplicate" type="submit">이 구성으로 복제</button></form></details>';
        }
        $tools .= "</section>";
        $html = str_replace("</main>", $tools . "</main>", $html);
    }
    if ($path === "/mypage" && isset($GLOBALS["user"]) && is_array($GLOBALS["user"])) {
        $token = namyu_escape(namyu_csrf_token());
        $withdraw =
            '<section class="settings-form danger-form"><div><h2>회원 탈퇴</h2><p>탈퇴하면 로그인은 즉시 종료됩니다. 게시글과 댓글은 작성자 정보 없이 유지됩니다.</p></div><form method="post" data-confirm="정말 탈퇴할까요? 이 작업은 되돌릴 수 없습니다."><input type="hidden" name="csrf_token" value="' .
            $token .
            '"><input type="hidden" name="action" value="withdraw"><label>현재 비밀번호<input type="password" name="current_password" required autocomplete="current-password"></label><label>확인 문구<input name="confirmation" required placeholder="회원 탈퇴"></label><button type="submit">회원 탈퇴</button></form></section>';
        $html = str_replace("</main>", $withdraw . "</main>", $html);
    }
    if ($path === "/admin/members" && isset($GLOBALS["selected"]) && is_array($GLOBALS["selected"])) {
        $characters = is_array($GLOBALS["memberCharacters"] ?? null) ? $GLOBALS["memberCharacters"] : [];
        $cards =
            '<section class="member-character-summary"><h3>연결된 캐릭터 <span>' .
            count($characters) .
            "명</span></h3>";
        if ($characters === []) {
            $cards .= "<p>연결된 캐릭터가 없습니다.</p>";
        } else {
            foreach ($characters as $character) {
                $id = (int) ($character["id"] ?? 0);
                $image = namyu_escape($character["imagePath"] ?? "");
                $cards .=
                    '<a href="/admin/characters?edit=' .
                    $id .
                    '">' .
                    ($image !== "" ? '<img src="' . $image . '" alt="">' : "<b>NO IMAGE</b>") .
                    "<span><strong>" .
                    namyu_escape($character["name"] ?? "이름 없음") .
                    "</strong><small>" .
                    (namyu_growth_enabled() ? namyu_escape($character["growthStage"] ?? "") . " · " : "") .
                    namyu_escape($character["status"] ?? "pending") .
                    "</small></span><em>관리</em></a>";
            }
        }
        $cards .= "</section>";
        $html = str_replace("</aside></div></main>", $cards . "</aside></div></main>", $html);
    }
    $links =
        '<link rel="stylesheet" href="/assets/css/editor/image-upload-preview.css?v=20261014-1"><script src="/assets/js/feature/image-upload-preview.js?v=20261014-1" defer></script>';
    if (str_contains($html, "data-confirm=")) {
        $links .= '<script src="/assets/js/feature/form-confirm.js?v=20261014-1" defer></script>';
    }
    if (
        str_contains($html, "data-chat-messages") &&
        !str_contains($html, "/assets/js/feature/community-chat.js")
    ) {
        $links .= '<script src="/assets/js/feature/community-chat.js" defer></script>';
    }
    if (
        (str_contains($html, "markdown-content") || str_contains($html, "data-markdown")) &&
        !str_contains($html, "/assets/css/feature/markdown.css")
    ) {
        $links .=
            '<link rel="stylesheet" href="/assets/css/feature/markdown.css?v=20261015-3"><script src="/assets/js/feature/markdown-editor.js?v=20261015-3" defer></script>';
    }
    if (str_contains($html, "data-chat-log") && !str_contains($html, "/assets/js/feature/fishing-chat.js")) {
        $links .= '<script src="/assets/js/feature/fishing-chat.js?v=20261015-3" defer></script>';
    }
    if (str_contains($html, "data-cast") && !str_contains($html, "/assets/js/feature/fishing.js")) {
        $links .= '<script src="/assets/js/feature/fishing.js?v=20261015-3" defer></script>';
    }
    if (str_contains($html, "chat-log") && !str_contains($html, "/assets/css/feature/chat.css")) {
        $links .= '<link rel="stylesheet" href="/assets/css/feature/chat.css?v=20261015-3">';
    }
    if (str_contains($html, "fishing-cast") && !str_contains($html, "/assets/css/feature/fishing.css")) {
        $links .= '<link rel="stylesheet" href="/assets/css/feature/fishing.css?v=20261015-3">';
    }
    if ($path === "/admin/members") {
        $links .= '<link rel="stylesheet" href="/assets/css/admin/admin-member-characters.css">';
    }
    if ($path === "/admin/pages") {
        $links .=
            '<link rel="stylesheet" href="/assets/css/editor/page-editor-layout-fix.css?v=20261015-6"><link rel="stylesheet" href="/assets/css/editor/page-editor-pan.css?v=20261014-4">';
    }
    if (str_starts_with($path, "/admin")) {
        $links .=
            '<link rel="stylesheet" href="/assets/css/admin/admin-list-filter.css"><script src="/assets/js/admin/admin-list-filter.js" defer></script>';
    }
    $html = str_replace(
        "</head>",
        '<link rel="stylesheet" href="/assets/css/core/fonts.css?v=20261015-3"></head>',
        $html,
    );
    if (!str_starts_with($path, "/admin")) {
        $links .=
            '<link rel="stylesheet" href="/assets/css/feature/mobile-common-menu.css?v=20261013-1"><script src="/assets/js/feature/mobile-common-menu.js?v=20261013-1" defer></script><script src="/assets/js/common/common-layer-fit.js?v=20261014-21" defer></script>';
    }
    if (!str_starts_with($path, "/admin") && isset($GLOBALS["document"]) && is_array($GLOBALS["document"])) {
        $seo = is_array($GLOBALS["document"]["seo"] ?? null) ? $GLOBALS["document"]["seo"] : [];
        $description = mb_substr(trim((string) ($seo["description"] ?? "")), 0, 160);
        if ($description !== "") {
            $links .= '<meta name="description" content="' . namyu_escape($description) . '">';
        }
        $mobile = $GLOBALS["document"]["mobile"] ?? [];
        if (is_array($mobile) && ($mobile["enabled"] ?? false) === true) {
            $mobileHeight = max(400, (int) ($mobile["height"] ?? 1080));
            $links .=
                '<style nonce="' .
                namyu_escape($styleNonce) .
                '">@media(max-width:720px){.published-page{aspect-ratio:390/' .
                $mobileHeight .
                "}}</style>";
        }
    }
    if (str_starts_with($path, "/admin")) {
        $links .= '<link rel="stylesheet" href="/assets/css/admin/admin-records.css?v=20261014-3">';
    }
    if (!str_contains($html, "/assets/css/feature/feature.css")) {
        $links .= '<link rel="stylesheet" href="/assets/css/feature/feature.css?v=20261013-1">';
    }
    if (str_starts_with($path, "/admin/boards/")) {
        $links .= '<script src="/assets/js/admin/admin-board-calendar.js?v=20261013-1" defer></script>';
    }
    if (str_starts_with($path, "/admin") && !str_contains($html, "/assets/css/admin/admin-unified.css")) {
        $links .= '<link rel="stylesheet" href="/assets/css/admin/admin-unified.css?v=20261013-1">';
    }
    if (!str_starts_with($path, "/admin") && $path !== "/install") {
        $links .= '<link rel="stylesheet" href="/assets/css/feature/community.css?v=20261014-21">';
    }
    if (str_starts_with($path, "/admin")) {
        $links .= '<link rel="stylesheet" href="/assets/css/admin/cms-admin.css?v=20261014-21">';
    }
    $html = str_replace("<style>", '<style nonce="' . namyu_escape($styleNonce) . '">', $html);
    return $links === "" ? $html : str_replace("</head>", $links . "</head>", $html);
});

if (str_starts_with($path, "/admin") && $path !== "/admin/upload" && namyu_is_admin()) {
    $adminNav = namyu_admin_global_nav_html($path);
    $adminSideNav = namyu_admin_side_nav_html($path);
    ob_start(static function (string $html) use ($adminNav, $adminSideNav): string {
        if (!str_contains($html, "</head>")) {
            return $html;
        }
        $html = str_replace(
            "</head>",
            '<link rel="stylesheet" href="/assets/css/admin/admin-global-nav.css?v=20261014-1"><script src="/assets/js/admin/admin-global-nav.js?v=20261014-1" defer></script></head>',
            $html,
        );
        $html =
            preg_replace("/(<aside[^>]*>.*?)(<nav[^>]*>.*?<\/nav>)/s", '$1' . $adminSideNav, $html, 1) ??
            $html;
        return preg_replace("/<body([^>]*)>/", '<body$1>' . $adminNav, $html, 1) ?? $html;
    });
}

if (preg_match('#^/preview/draft/([a-z0-9-]+)$#', $path, $draftMatch) === 1) {
    if (!namyu_is_admin()) {
        http_response_code(403);
        exit();
    }
    if (!isset(namyu_editable_pages()[$draftMatch[1]])) {
        http_response_code(404);
        exit();
    }
    $pageKey = $draftMatch[1];
    $draftPreview = true;
    header("Cache-Control: no-store");
    require dirname(__DIR__) . "/app/views/page/editable-public.php";
    exit();
}
if (preg_match('#^/preview/template/([a-z0-9-]+)$#', $path, $previewMatch) === 1) {
    if (!namyu_is_admin()) {
        http_response_code(403);
        exit();
    }
    $pageKey = $previewMatch[1];
    $meta = namyu_editable_pages()[$pageKey] ?? null;
    if (is_array($meta) && in_array($meta["kind"] ?? "template", ["template", "menu-template"], true)) {
        require dirname(__DIR__) . "/app/views/page/editable-public.php";
        exit();
    }
}
// Native board controllers retain their permission checks and POST handling.
if (preg_match('#^/board/([a-z0-9][a-z0-9-]{1,78})$#', $path, $layoutBoardMatch) === 1 && empty($_GET['legacy'])) {
    $layoutBoard = namyu_board_by_slug($layoutBoardMatch[1]);
    if (is_array($layoutBoard)) {
        $layoutKey = !empty($_GET['edit']) || (string) ($_GET['mode'] ?? '') === 'write' ? 'board-write' : (!empty($_GET['id']) ? 'board-detail' : 'board-list');
        if ($layoutKey === 'board-list') {
            $menuLayout = namyu_menu_template_for_path($path, $site);
            foreach (namyu_menu_templates() as $entry) {
                if (($entry['pageKey'] ?? '') === $menuLayout && namyu_template_source((string) ($entry['sourceTemplateKey'] ?? '')) === 'board-list') $layoutKey = $menuLayout;
            }
        }
        $layoutDocument = namyu_page_document($layoutKey);
        $hasRegion = array_filter($layoutDocument['blocks'] ?? [], static fn(array $block): bool => ($block['type'] ?? '') === 'board-region' || ($block['id'] ?? '') === 'template-content');
        if ($hasRegion !== []) {
            $pageKey = $layoutKey;
            require dirname(__DIR__) . '/app/views/page/editable-public.php';
            exit();
        }
    }
}
$nativeAction =
    $_SERVER["REQUEST_METHOD"] === "POST" ||
    !empty($_GET["id"]) ||
    !empty($_GET["edit"]) ||
    !empty($_GET["mode"]) ||
    !empty($_GET["doc"]) ||
    !empty($_GET["room"]) ||
    !empty($_GET["legacy"]);
$calendarRoute =
    preg_match('#^/board/([a-z0-9-]+)$#', $path, $calendarMatch) === 1
        ? namyu_board_by_slug($calendarMatch[1])
        : null;
$menuTemplateKey =
    $nativeAction || ($calendarRoute["displayType"] ?? "") === "calendar"
        ? null
        : namyu_menu_template_for_path($path, $site);
if ($menuTemplateKey !== null && isset(namyu_editable_pages()[$menuTemplateKey])) {
    $pageKey = $menuTemplateKey;
    require dirname(__DIR__) . "/app/views/page/editable-public.php";
    exit();
}
if ($path === "/home") {
    $pageKey = "home";
    require dirname(__DIR__) . "/app/views/page/editable-public.php";
    exit();
}
if ($path === "/guide") {
    $pageKey = "guide";
    require dirname(__DIR__) . "/app/views/page/editable-public.php";
    exit();
}
if ($path === "/board/notice" && isset($_GET["legacy"])) {
    $_GET["id"] = max(0, (int) $_GET["legacy"]);
    require dirname(__DIR__) . "/app/views/board/notices.php";
    exit();
}
if (preg_match('#^/board/([a-z0-9][a-z0-9-]{1,78})$#', $path, $boardMatch) === 1) {
    $boardSlug = $boardMatch[1];
    $routeBoard = namyu_board_by_slug($boardSlug);
    if (
        is_array($routeBoard) &&
        ($routeBoard["displayType"] ?? "") === "calendar" &&
        empty($_GET["id"]) &&
        empty($_GET["edit"]) &&
        empty($_GET["mode"])
    ) {
        require dirname(__DIR__) . "/app/views/board/board-calendar.php";
        exit();
    }
    require dirname(__DIR__) . "/app/views/board/board.php";
    exit();
}
if ($path === "/login") {
    require dirname(__DIR__) . "/app/views/account/login.php";
    exit();
}
if ($path === "/register") {
    require dirname(__DIR__) . "/app/views/account/register.php";
    exit();
}
if ($path === "/mypage") {
    require dirname(__DIR__) . "/app/views/account/mypage.php";
    exit();
}
if (preg_match('#^/member/([1-9][0-9]*)$#', $path, $memberMatch) === 1) {
    $memberId = (int) $memberMatch[1];
    require dirname(__DIR__) . "/app/views/character/member-profile.php";
    exit();
}
if ($path === "/characters") {
    require dirname(__DIR__) . "/app/views/character/characters.php";
    exit();
}
if ($path === "/world") {
    require dirname(__DIR__) . "/app/views/world/world.php";
    exit();
}
if ($path === "/myroom") {
    require dirname(__DIR__) . "/app/views/room/myroom.php";
    exit();
}
if ($path === "/inventory") {
    require dirname(__DIR__) . "/app/views/inventory/inventory.php";
    exit();
}
if ($path === "/shop") {
    require dirname(__DIR__) . "/app/views/shop/shop.php";
    exit();
}
if (str_starts_with($path, "/party") && !namyu_party_config()["enabled"]) {
    if ($path !== "/party") {
        http_response_code(403);
        header("Content-Type: application/json; charset=utf-8");
        echo json_encode(["error" => "파티 기능을 사용하지 않습니다."], JSON_UNESCAPED_UNICODE);
        exit();
    }
    http_response_code(404);
    require dirname(__DIR__) . "/app/views/partials/not-found.php";
    exit();
}
if ($path === "/party") {
    require dirname(__DIR__) . "/app/views/explore/party.php";
    exit();
}
if ($path === "/party/poll" || $path === "/party/action") {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    $partyUser = namyu_current_user();
    $partyId = max(0, (int) ($_GET["id"] ?? ($_POST["party_id"] ?? 0)));
    if ($partyUser === null || namyu_party_member_character($partyId, (int) $partyUser["id"]) === null) {
        http_response_code(403);
        echo json_encode(["error" => "파티 멤버만 볼 수 있습니다."], JSON_UNESCAPED_UNICODE);
        exit();
    }
    try {
        if ($path === "/party/action") {
            if ($_SERVER["REQUEST_METHOD"] !== "POST" || !namyu_verify_csrf()) {
                throw new RuntimeException("요청이 만료되었습니다. 새로고침해 주세요.");
            }
            namyu_party_touch($partyId, (int) $partyUser["id"]);
            namyu_party_action((int) $partyUser["id"], $partyId, (string) ($_POST["action"] ?? ""), $_POST);
            echo json_encode(namyu_party_view($partyId, (int) $partyUser["id"], max(0, (int) ($_POST["after"] ?? 0))), JSON_UNESCAPED_UNICODE);
            exit();
        }
        $partyView = namyu_party_poll($partyId, (int) $partyUser["id"], (int) ($_GET["rev"] ?? -1), max(0, (int) ($_GET["after"] ?? 0)));
        if ($partyView === null) {
            http_response_code(204);
            exit();
        }
        echo json_encode($partyView, JSON_UNESCAPED_UNICODE);
    } catch (Throwable $partyError) {
        http_response_code(422);
        echo json_encode(["error" => $partyError instanceof RuntimeException && !$partyError instanceof PDOException ? $partyError->getMessage() : "처리하지 못했습니다. 다시 시도해 주세요."], JSON_UNESCAPED_UNICODE);
    }
    exit();
}
if ($path === "/skills") {
    require dirname(__DIR__) . "/app/views/explore/skills.php";
    exit();
}
if (in_array($path, ['/adventure', '/admin/adventure'], true)) {
    require dirname(__DIR__) . '/app/views/explore/adventure.php';
    exit();
}
if ($path === "/explore/poll") {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Type: application/json; charset=utf-8");
    header("Cache-Control: no-store");
    $pollRegion = max(0, (int) ($_GET["region"] ?? 0));
    $pollAfter = max(0, (int) ($_GET["after"] ?? 0));
    $pollUser = namyu_current_user();
    $publishedRegions = array_column(namyu_explore_regions(false), "id");
    if (!in_array($pollRegion, $publishedRegions)) {
        http_response_code(403);
        echo json_encode(["error" => "지역을 확인해 주세요."]);
        exit();
    }
    if ($_SERVER["REQUEST_METHOD"] === "POST" && ($pollUser === null || !namyu_verify_csrf())) {
        http_response_code(403);
        echo json_encode(["error" => "로그인과 요청 권한을 확인해 주세요."]);
        exit();
    }
    if ($pollUser !== null && $pollRegion > 0) {
        namyu_touch_presence((int) $pollUser["id"], "explore:" . $pollRegion);
        if (
            $_SERVER["REQUEST_METHOD"] === "POST" &&
            ($_POST["action"] ?? "") === "say" &&
            namyu_verify_csrf()
        ) {
            if (!namyu_post_region_message((int) $pollUser["id"], $pollRegion, (string) ($_POST["body"] ?? ""))) {
                http_response_code(422);
                echo json_encode(["error" => "내용을 확인해 주세요."]);
                exit();
            }
        }
    }
    $pollMessages = namyu_region_messages($pollRegion, 50, $pollAfter);
    $pollOnline = namyu_online_characters("explore:" . $pollRegion);
    echo json_encode(
        [
            "messages" => array_map(
                static fn(array $m): array => [
                    "id" => (int) $m["id"],
                    "name" => (string) ($m["characterName"] ?: ($m["authorName"] ?: "알 수 없음")),
                    "image" => (string) ($m["characterImage"] ?? ""),
                    "body" => (string) $m["body"],
                    "time" => substr((string) $m["createdAt"], 11, 5),
                ],
                $pollMessages,
            ),
            "online" => array_map(
                static fn(array $o): array => [
                    "name" => (string) ($o["characterName"] ?: '캐릭터 미등록'),
                    "image" => (string) ($o["characterImage"] ?? ""),
                ],
                $pollOnline,
            ),
        ],
        JSON_UNESCAPED_UNICODE,
    );
    exit();
}
if ($path === "/explore") {
    require dirname(__DIR__) . "/app/views/explore/explore.php";
    exit();
}
if ($path === "/fishing/poll") {
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header("Content-Type: application/json; charset=utf-8");
    $pollSpot = max(0, (int) ($_GET["spot"] ?? 0));
    $pollAfter = max(0, (int) ($_GET["after"] ?? 0));
    $pollUser = namyu_current_user();
    header("Cache-Control: no-store");
    $publishedSpots = array_column(namyu_fishing_spots(false), "id");
    if (!in_array($pollSpot, $publishedSpots)) {
        http_response_code(403);
        echo json_encode(["error" => "낚시터를 확인해 주세요."]);
        exit();
    }
    if ($_SERVER["REQUEST_METHOD"] === "POST" && ($pollUser === null || !namyu_verify_csrf())) {
        http_response_code(403);
        echo json_encode(["error" => "로그인과 요청 권한을 확인해 주세요."]);
        exit();
    }
    if ($pollUser !== null && $pollSpot > 0) {
        namyu_touch_presence((int) $pollUser["id"], "fishing:" . $pollSpot);
        if (
            $_SERVER["REQUEST_METHOD"] === "POST" &&
            ($_POST["action"] ?? "") === "say" &&
            namyu_verify_csrf()
        ) {
            if (!namyu_post_spot_message((int) $pollUser["id"], $pollSpot, (string) ($_POST["body"] ?? ""))) {
                http_response_code(422);
                echo json_encode(["error" => "내용을 확인해 주세요."]);
                exit();
            }
        }
    }
    $pollMessages = namyu_spot_messages($pollSpot, 50, $pollAfter);
    $pollOnline = namyu_online_characters("fishing:" . $pollSpot);
    echo json_encode(
        [
            "messages" => array_map(
                static fn(array $m): array => [
                    "id" => (int) $m["id"],
                    "name" => (string) ($m["characterName"] ?: ($m["authorName"] ?: "알 수 없음")),
                    "image" => (string) ($m["characterImage"] ?? ""),
                    "body" => (string) $m["body"],
                    "time" => substr((string) $m["createdAt"], 11, 5),
                ],
                $pollMessages,
            ),
            "online" => array_map(
                static fn(array $o): array => [
                    "name" => (string) ($o["characterName"] ?: '캐릭터 미등록'),
                    "image" => (string) ($o["characterImage"] ?? ""),
                ],
                $pollOnline,
            ),
        ],
        JSON_UNESCAPED_UNICODE,
    );
    exit();
}
if ($path === "/fishing") {
    require dirname(__DIR__) . "/app/views/fishing/fishing.php";
    exit();
}
if ($path === "/chat") {
    require dirname(__DIR__) . "/app/views/chat/chat.php";
    exit();
}
if (
    array_key_exists($path, [
        "/characters" => true,
        "/world" => true,
        "/explore" => true,
        "/fishing" => true,
        "/inventory" => true,
        "/shop" => true,
        "/chat" => true,
        "/mypage" => true,
    ])
) {
    require dirname(__DIR__) . "/app/views/site/feature.php";
    exit();
}
if ($path === "/admin") {
    require dirname(__DIR__) . "/app/views/admin/admin.php";
    exit();
}
// 공통 표시 요소는 별도 설정 폼이 아니라 1920×1080 공통 캔버스에서 편집한다.
if ($path === "/admin/header") {
    namyu_redirect("/admin/pages/?page=common-header");
}
if ($path === "/admin/menus") {
    require dirname(__DIR__) . "/app/views/admin/admin-menus.php";
    exit();
}
if ($path === "/admin/boards") {
    require dirname(__DIR__) . "/app/views/admin/admin-boards.php";
    exit();
}
if ($path === "/admin/members") {
    require dirname(__DIR__) . "/app/views/admin/admin-members-v2.php";
    exit();
}
if ($path === "/admin/characters") {
    require dirname(__DIR__) . "/app/views/admin/admin-characters.php";
    exit();
}
if ($path === "/admin/world") {
    require dirname(__DIR__) . "/app/views/admin/admin-world.php";
    exit();
}
if ($path === "/admin/item-categories") {
    require dirname(__DIR__) . "/app/views/admin/admin-item-categories.php";
    exit();
}
if ($path === "/admin/rooms") {
    require dirname(__DIR__) . "/app/views/admin/admin-rooms.php";
    exit();
}
if ($path === "/admin/character-fields") {
    require dirname(__DIR__) . "/app/views/admin/admin-character-fields.php";
    exit();
}
if ($path === "/admin/stats") {
    require dirname(__DIR__) . "/app/views/admin/admin-stats.php";
    exit();
}
if ($path === "/admin/common-elements") {
    require dirname(__DIR__) . "/app/views/admin/admin-common-elements.php";
    exit();
}
if ($path === "/admin/items") {
    require dirname(__DIR__) . "/app/views/admin/admin-items-v2.php";
    exit();
}
if ($path === "/admin/explore") {
    require dirname(__DIR__) . "/app/views/admin/admin-explore.php";
    exit();
}
if ($path === "/admin/fishing") {
    require dirname(__DIR__) . "/app/views/admin/admin-fishing-v2.php";
    exit();
}
if ($path === "/admin/chat") {
    require dirname(__DIR__) . "/app/views/admin/admin-chat.php";
    exit();
}
if ($path === "/admin/status") {
    require dirname(__DIR__) . "/app/views/admin/admin-status.php";
    exit();
}
if ($path === "/admin/backup") {
    require dirname(__DIR__) . "/app/views/admin/admin-backup.php";
    exit();
}
if (preg_match('#^/admin/boards/([1-9][0-9]*)$#', $path, $boardAdminMatch) === 1) {
    $boardAdminId = (int) $boardAdminMatch[1];
    require dirname(__DIR__) . "/app/views/admin/admin-board.php";
    exit();
}
if ($path === "/admin/templates") {
    require dirname(__DIR__) . "/app/views/admin/admin-templates.php";
    exit();
}
if ($path === "/admin/page-revisions") {
    require dirname(__DIR__) . "/app/views/admin/admin-page-revisions.php";
    exit();
}
if ($path === "/admin/custom-pages") {
    require dirname(__DIR__) . "/app/views/admin/admin-custom-pages.php";
    exit();
}
if ($path === "/admin/notices") {
    require dirname(__DIR__) . "/app/views/admin/admin-notices.php";
    exit();
}
if ($path === "/admin/pages") {
    require dirname(__DIR__) . "/app/views/page/page-editor.php";
    exit();
}
if ($path === "/admin/upload") {
    require dirname(__DIR__) . "/app/views/partials/image-upload.php";
    exit();
}
if ($path === "/media") {
    require dirname(__DIR__) . "/app/views/partials/media.php";
    exit();
}
if (preg_match('#^/p/([a-z0-9][a-z0-9-]{1,78})$#', $path, $customMatch) === 1) {
    $pageKey = "custom-" . $customMatch[1];
    if (array_key_exists($pageKey, namyu_editable_pages())) {
        require dirname(__DIR__) . "/app/views/page/editable-public.php";
        exit();
    }
}
if ($path !== "/") {
    http_response_code(404);
    require dirname(__DIR__) . "/app/views/partials/not-found.php";
    exit();
}
$pageKey = "intro";
require dirname(__DIR__) . "/app/views/page/editable-public.php";
