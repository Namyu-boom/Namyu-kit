<?php
declare(strict_types=1);
if (!namyu_is_owner()) {
    namyu_redirect("/admin");
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = "";
$currentUser = namyu_current_user();

if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!namyu_verify_csrf()) {
        $error = "요청이 만료되었습니다.";
    } elseif (($_POST["action"] ?? "") === "download") {
        $adminPassword = (string) ($_POST["admin_password"] ?? "");
        $backupPassphrase = (string) ($_POST["backup_password"] ?? "");

        if (!password_verify($adminPassword, (string) ($currentUser["passwordHash"] ?? ""))) {
            $error = "현재 관리자 계정의 비밀번호가 일치하지 않습니다.";
        } elseif (mb_strlen($backupPassphrase) < 8) {
            $error = "백업 암호화 비밀번호는 8자 이상이어야 합니다.";
        } else {
            $backup = namyu_create_backup();
            $encrypted = namyu_encrypt_backup($backup, $backupPassphrase);
            namyu_audit("backup.download", "system", "database", "Encrypted export");
            header("Content-Type: application/json; charset=UTF-8");
            header('Content-Disposition: attachment; filename="namyu-backup-' . date("Ymd-His") . '.enc"');
            echo $encrypted;
            exit();
        }
    } elseif (($_POST["action"] ?? "") === "restore") {
        $adminPassword = (string) ($_POST["admin_password"] ?? "");
        $backupPassphrase = (string) ($_POST["backup_password"] ?? "");
        $file = $_FILES["backup"] ?? null;

        if (!password_verify($adminPassword, (string) ($currentUser["passwordHash"] ?? ""))) {
            $error = "현재 관리자 계정의 비밀번호가 일치하지 않습니다.";
        } elseif (!is_array($file) || ($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $error = "백업 파일을 선택해 주세요.";
        } elseif ($backupPassphrase === "") {
            $error = "백업 암호화 비밀번호를 입력해 주세요.";
        } else {
            $raw = (string) file_get_contents((string) $file["tmp_name"]);
            $decoded = namyu_decrypt_backup($raw, $backupPassphrase);
            if (!is_array($decoded)) {
                $error = "백업 암호가 일치하지 않거나 지원하지 않는 백업 파일 형식입니다.";
            } elseif (namyu_restore_backup($decoded, $currentUser)) {
                namyu_redirect("/admin/backup?restored=1");
            } else {
                $error = "복원할 수 없는 백업 데이터입니다. 테이블 구성을 확인해 주세요.";
            }
        }
    }
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>백업·복원 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-boards.css" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css" />
    </head>
    <body class="admin-page board-admin-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav></nav>
            </aside>
            <main>
                <header>
                    <div>
                        <p>시스템 보안</p>
                        <h1>암호화 백업·복원</h1>
                        <span>DB 주요 테이블을 안전하게 암호화하여 내려받고 복원합니다 (총괄 관리자 전용).</span>
                    </div>
                </header>
                <?php if (($_GET["restored"] ?? "") === "1"): ?>
                <div class="admin-alert success">백업을 안전하게 복원했습니다. 복원을 실행한 총괄 관리자 계정은 유지되었습니다.</div>
                <?php endif; ?>
                <?php if ($error !== ""): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>암호화 백업 다운로드</h2>
                            <p>백업 파일은 AES-256-GCM으로 암호화되어 회원의 개인정보와 비밀번호 해시를 안전하게 보호합니다.</p>
                        </div>
                    </div>
                    <form method="post" class="settings-form">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="download" />
                        <label>
                            백업 암호화 비밀번호 (복원 시 필요, 8자 이상)
                            <input type="password" name="backup_password" minlength="8" required placeholder="백업 파일 복호화에 사용할 비밀번호" autocomplete="new-password" />
                        </label>
                        <label>
                            현재 계정 비밀번호 확인
                            <input type="password" name="admin_password" required placeholder="본인 인증용 현재 비밀번호" autocomplete="current-password" />
                        </label>
                        <button type="submit">암호화 백업 다운로드 (.enc)</button>
                    </form>
                </section>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>암호화 백업 복원</h2>
                            <p>백업 파일을 복호화하여 DB를 교체 복원합니다. 복원 직전의 DB 사본은 서버에 안전하게 자동 보관됩니다.</p>
                        </div>
                    </div>
                    <form
                        method="post"
                        enctype="multipart/form-data"
                        class="settings-form"
                        data-confirm="현재 데이터를 백업 파일 내용으로 교체 복원할까요?"
                    >
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="restore" />
                        <label>
                            암호화 백업 파일 (.enc / .json)
                            <input type="file" name="backup" accept=".enc,.json,application/json" required />
                        </label>
                        <label>
                            백업 암호화 비밀번호
                            <input type="password" name="backup_password" required placeholder="백업 생성 시 설정했던 비밀번호" autocomplete="current-password" />
                        </label>
                        <label>
                            현재 계정 비밀번호 확인
                            <input type="password" name="admin_password" required placeholder="본인 인증용 현재 비밀번호" autocomplete="current-password" />
                        </label>
                        <button type="submit">복원하기</button>
                    </form>
                </section>
            </main>
        </div>
    </body>
</html>
