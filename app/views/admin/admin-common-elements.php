<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $v): string => namyu_escape($v);
$error = '';
$routes = [
    '/' => '인트로',
    '/home' => '홈',
    '/guide' => '이용 안내',
    '/characters' => '캐릭터',
    '/world' => '세계관',
    '/explore' => '탐색',
    '/fishing' => '낚시',
    '/inventory' => '인벤토리',
    '/shop' => '상점',
    '/chat' => '채팅',
    '/mypage' => '마이페이지',
    '/login' => '로그인',
    '/register' => '회원가입',
    '/myroom' => '마이룸',
];
foreach (namyu_boards() as $board) {
    $routes['/board/' . $board['slug']] = $board['name'];
}
foreach (namyu_custom_pages() as $page) {
    $routes['/p/' . $page['slug']] = $page['label'];
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } else {
        $next = namyu_site_config();
        $next['header']['commonEnabled'] = isset($_POST['common_enabled']);
        $submitted = is_array($_POST['hidden_routes'] ?? null) ? $_POST['hidden_routes'] : [];
        $next['header']['hiddenCommonRoutes'] = array_values(array_intersect(array_keys($routes), $submitted));
        if (namyu_save_site_config($next)) {
            namyu_redirect('/admin/common-elements?saved=1');
        }
        $error = '설정을 저장하지 못했습니다.';
    }
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>공통 요소 표시 설정</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
    </head>
    <body class="admin-page">
        <div class="admin-layout">
            <aside><nav></nav></aside>
            <main>
                <header>
                    <h1>공통 요소 표시 설정</h1>
                    <a href="/admin/pages/?page=common-header">공통 요소 디자인 편집</a>
                </header>
                <?php if($error): ?>
                <p class="admin-alert error"><?= $escape($error) ?></p>
                <?php endif; ?>
                <?php if(isset($_GET['saved'])): ?>
                <p class="admin-alert success">저장했습니다.</p>
                <?php endif; ?>
                <form method="post" class="settings-form common-settings">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <label>
                        <input name="common_enabled" type="checkbox" value="1" <?= $site['header']['commonEnabled'] ?? true ? ' checked' : '' ?> />
                        전체 메뉴에서 공통 요소 표시
                    </label>
                    <fieldset>
                        <legend>공통 요소를 숨길 페이지</legend>
                        <div class="route-visibility-list">
                            <?php foreach($routes as $route=>$label): ?>
                            <label>
                                <input name="hidden_routes[]" type="checkbox" value="<?= $escape($route) ?>" <?= in_array($route, $site['header']['hiddenCommonRoutes'] ?? [], true) ? ' checked' : '' ?> />
                                <?= $escape($label) ?>
                            </label>
                            <?php endforeach; ?>
                        </div>
                    </fieldset>
                    <button type="submit">저장</button>
                </form>
            </main>
        </div>
    </body>
</html>
