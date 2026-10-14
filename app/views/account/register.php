<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
if (namyu_current_user() !== null) {
    namyu_redirect('/mypage');
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif ((string) ($_POST['password'] ?? '') !== (string) ($_POST['password_confirm'] ?? '')) {
        $error = '비밀번호 확인이 일치하지 않습니다.';
    } else {
        $id = namyu_create_user($_POST);
        if ($id !== null) {
            $user = namyu_user($id);
            if ($user !== null) {
                namyu_login_user($user);
            }
            namyu_redirect('/mypage');
        }
        $error = '입력값을 확인해 주세요. 아이디 또는 이메일이 이미 사용 중일 수 있습니다.';
    }
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>회원가입 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
    </head>
    <body class="admin-page">
        <main class="admin-login">
            <a class="admin-brand" href="/home">NAMYU KIT</a>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                <h1>회원가입</h1>
                <p>아이디는 영문 소문자, 숫자, 밑줄 3~30자입니다.</p>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <label>
                    아이디
                    <input name="username" pattern="[a-z0-9_]{3,30}" required autocomplete="username" />
                </label>
                <label>
                    이메일
                    <input type="email" name="email" required autocomplete="email" />
                </label>
                <label>
                    표시 이름
                    <input name="displayName" maxlength="100" required />
                </label>
                <label>
                    비밀번호
                    <input type="password" name="password" minlength="8" required autocomplete="new-password" />
                </label>
                <label>
                    비밀번호 확인
                    <input type="password" name="password_confirm" minlength="8" required autocomplete="new-password" />
                </label>
                <button type="submit">가입하기</button>
                <a href="/login">이미 계정이 있어요</a>
            </form>
        </main>
    </body>
</html>
