<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$user = namyu_current_user();
$next = (string) ($_GET['next'] ?? ($_POST['next'] ?? '/home'));
if (!str_starts_with($next, '/') || str_starts_with($next, '//')) {
    $next = '/home';
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif (($_POST['action'] ?? '') === 'logout') {
        namyu_logout_user();
        namyu_redirect('/login');
    } else {
        $authenticated = namyu_authenticate_user(
            (string) ($_POST['identifier'] ?? ''),
            (string) ($_POST['password'] ?? ''),
        );
        if ($authenticated !== null) {
            namyu_login_user($authenticated, ($_POST['remember'] ?? '') === '1');
            namyu_redirect($next);
        }
        $error = '아이디 또는 비밀번호가 올바르지 않습니다.';
    }
    $user = namyu_current_user();
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>로그인 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
    </head>
    <body class="admin-page">
        <main class="admin-login">
            <a class="admin-brand" href="/home">NAMYU KIT</a>
            <?php if($user!==null): ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                <input type="hidden" name="action" value="logout" />
                <h1><?= $escape($user['displayName'] ?? ($user['username'] ?? '회원')) ?></h1>
                <p>로그인되어 있습니다.</p>
                <?php if(namyu_is_admin()): ?>
                <a href="/admin/">관리자 화면으로 이동</a>
                <?php endif; ?>
                <button type="submit">로그아웃</button>
            </form>
            <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                <input type="hidden" name="next" value="<?= $escape($next) ?>" />
                <h1>로그인</h1>
                <a href="/forgot-password">비밀번호 찾기</a>
                <p>회원 계정으로 로그인해 주세요.</p>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <label>
                    아이디 또는 이메일
                    <input type="text" name="identifier" autocomplete="username" required autofocus />
                </label>
                <label>
                    비밀번호
                    <input type="password" name="password" autocomplete="current-password" required />
                </label>
                <label>
                    <input type="checkbox" name="remember" value="1" />
                    로그인 상태 유지 (30일)
                </label>
                <button type="submit">로그인</button>
            </form>
            <?php endif; ?>
        </main>
    </body>
</html>
