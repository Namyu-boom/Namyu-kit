<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$installed = (namyu_db_configured() || namyu_is_install_locked()) && !isset($databaseError);
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $installed) {
    http_response_code(403);
    $error = '설치가 이미 완료되었습니다.';
} elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } else {
        $config = [
            'host' => trim((string) ($_POST['host'] ?? '')),
            'port' => max(1, min(65535, (int) ($_POST['port'] ?? 3306))),
            'database' => trim((string) ($_POST['database'] ?? '')),
            'username' => trim((string) ($_POST['username'] ?? '')),
            'password' => (string) ($_POST['db_password'] ?? ''),
        ];
        $adminName = trim((string) ($_POST['admin_username'] ?? ''));
        $adminEmail = trim((string) ($_POST['admin_email'] ?? ''));
        $adminPassword = (string) ($_POST['admin_password'] ?? '');
        if (
            $config['host'] === '' ||
            $config['database'] === '' ||
            $config['username'] === '' ||
            $adminName === '' ||
            !filter_var($adminEmail, FILTER_VALIDATE_EMAIL) ||
            strlen($adminPassword) < 10
        ) {
            $error = 'DB 정보와 관리자 정보를 확인해 주세요. 관리자 비밀번호는 10자 이상이어야 합니다.';
        } else {
            try {
                namyu_connect($config);
                $contents = "<?php\ndeclare(strict_types=1);\nreturn " . var_export($config, true) . ";\n";
                $path = namyu_data_path('database.php');
                if (file_put_contents($path, $contents, LOCK_EX) === false) {
                    throw new RuntimeException('설정 파일을 저장하지 못했습니다.');
                }
                namyu_migrate();
                $db = namyu_db();
                $hash = password_hash($adminPassword, PASSWORD_DEFAULT);
                $stmt = $db->prepare(
                    'INSERT INTO users (username,email,display_name,password_hash,role,active) VALUES (?,?,?,? ,"owner",1) ON DUPLICATE KEY UPDATE email=VALUES(email),display_name=VALUES(display_name),password_hash=VALUES(password_hash),role="owner",active=1',
                );
                $stmt->execute([$adminName, $adminEmail, '관리자', $hash]);
                namyu_write_install_lock();
                namyu_redirect('/login/?next=/admin/');
            } catch (Throwable $exception) {
                $error = 'MariaDB에 연결하거나 설치할 수 없습니다. 접속 정보와 DB 권한을 확인해 주세요.';
            };
        }
    }
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>NAMYU KIT 설치</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
    </head>
    <body class="admin-page">
        <main class="admin-login">
            <a class="admin-brand" href="/">NAMYU KIT</a>
            <?php if($installed): ?>
            <form>
                <h1>설치 완료</h1>
                <p>MariaDB 설정이 완료되어 있습니다.</p>
                <a href="/home">홈페이지로 이동</a>
            </form>
            <?php else: ?>
            <form method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                <h1>MariaDB 설치</h1>
                <p>카페24에서 발급받은 DB 정보와 초기 관리자 계정을 입력해 주세요.</p>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <?php if(isset($databaseError)): ?>
                <div class="admin-alert error">현재 DB에 연결할 수 없습니다. 설정을 다시 확인해 주세요.</div>
                <?php endif; ?>
                <label>
                    DB 호스트
                    <input name="host" required value="<?= $escape($_POST['host'] ?? 'localhost') ?>" />
                </label>
                <label>
                    DB 포트
                    <input name="port" type="number" min="1" max="65535" required value="<?= $escape($_POST['port'] ?? '3306') ?>" />
                </label>
                <label>
                    DB 이름
                    <input name="database" required value="<?= $escape($_POST['database'] ?? '') ?>" />
                </label>
                <label>
                    DB 사용자
                    <input name="username" required value="<?= $escape($_POST['username'] ?? '') ?>" />
                </label>
                <label>
                    DB 비밀번호
                    <input name="db_password" type="password" autocomplete="new-password" />
                </label>
                <hr />
                <label>
                    관리자 아이디
                    <input name="admin_username" required autocomplete="username" value="<?= $escape($_POST['admin_username'] ?? 'admin') ?>" />
                </label>
                <label>
                    관리자 이메일
                    <input name="admin_email" type="email" required value="<?= $escape($_POST['admin_email'] ?? '') ?>" />
                </label>
                <label>
                    관리자 비밀번호
                    <input name="admin_password" type="password" minlength="10" required autocomplete="new-password" />
                </label>
                <button type="submit">설치하기</button>
            </form>
            <?php endif; ?>
        </main>
    </body>
</html>
