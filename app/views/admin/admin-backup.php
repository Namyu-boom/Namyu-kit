<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect("/admin");
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = "";
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    if (!namyu_verify_csrf()) {
        $error = "요청이 만료되었습니다.";
    } elseif (($_POST["action"] ?? "") === "download") {
        $backup = namyu_create_backup();
        namyu_audit("backup.download", "system", "database", "JSON export");
        header("Content-Type: application/json; charset=UTF-8");
        header('Content-Disposition: attachment; filename="namyu-backup-' . date("Ymd-His") . '.json"');
        echo json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit();
    } elseif (($_POST["action"] ?? "") === "restore") {
        $file = $_FILES["backup"] ?? null;
        if (!is_array($file) || ($file["error"] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $error = "백업 파일을 선택해 주세요.";
        } else {
            $decoded = json_decode((string) file_get_contents((string) $file["tmp_name"]), true);
            if (is_array($decoded) && namyu_restore_backup($decoded)) {
                namyu_redirect("/admin/backup?restored=1");
            }
            $error = "복원할 수 없는 백업 파일입니다.";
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
                        <p>백업</p>
                        <h1>백업·복원</h1>
                        <span>DB 주요 테이블을 JSON 파일로 내려받고 복원합니다.</span>
                    </div>
                </header>
                <?php if (($_GET["restored"] ?? "") === "1"): ?>
                <div class="admin-alert success">백업을 복원했습니다.</div>
                <?php endif; ?>
                <?php if ($error !== ""): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>백업 다운로드</h2>
                            <p>이미지와 첨부파일은 서버의 data/uploads, data/attachments 폴더를 별도로 보관해 주세요.</p>
                        </div>
                    </div>
                    <form method="post" class="settings-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="download" />
                        <button type="submit">JSON 백업 다운로드</button>
                    </form>
                </section>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>백업 복원</h2>
                            <p>현재 DB 내용을 백업 파일 내용으로 교체합니다. 복원 전 DB 사본은 서버의 data/backups에 자동 저장됩니다. 현재 형식의 모든 테이블이 포함된 백업을 사용해 주세요.</p>
                        </div>
                    </div>
                    <form
                        method="post"
                        enctype="multipart/form-data"
                        class="settings-form"
                        data-confirm="현재 데이터를 백업 파일로 교체할까요?"
                    >
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="restore" />
                        <label>
                            백업 JSON
                            <input type="file" name="backup" accept="application/json" required />
                        </label>
                        <button type="submit">복원하기</button>
                    </form>
                </section>
            </main>
        </div>
    </body>
</html>
