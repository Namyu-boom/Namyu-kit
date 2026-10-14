<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$checks = [
    'DB 연결' => true,
    '설치 잠금 파일' => namyu_is_install_locked(),
    '업로드 폴더' => is_dir(namyu_data_path('uploads')) && is_writable(namyu_data_path('uploads')),
    'data 폴더 쓰기' => is_writable(namyu_data_path()),
];
$logs = namyu_audit_logs(100);
$reports = namyu_content_reports();
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif (($_POST['action'] ?? '') === 'cleanup-media') {
        namyu_redirect('/admin/status?media_deleted=' . namyu_cleanup_unused_media());
    } elseif (in_array($_POST['action'] ?? '', ['resolve-report', 'hide-report-target'], true)) {
        if (
            namyu_resolve_content_report(
                max(0, (int) ($_POST['report_id'] ?? 0)),
                ($_POST['action'] ?? '') === 'hide-report-target',
            )
        ) {
            namyu_redirect('/admin/status?report_processed=1');
        }
        $error = '신고를 처리하지 못했습니다.';
    }
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>상태·로그 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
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
                        <p>상태</p>
                        <h1>상태·로그</h1>
                        <span>운영 환경 점검과 관리자 작업 기록입니다.</span>
                    </div>
                </header>
                <?php if(isset($_GET['media_deleted'])): ?>
                <div class="admin-alert success">미사용 이미지 <?= (int) $_GET['media_deleted'] ?>개를 정리했습니다.</div>
                <?php endif; ?>
                <?php if(isset($_GET['report_processed'])): ?>
                <div class="admin-alert success">신고를 처리했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>상태 점검</h2></div>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($checks as $label=>$ok): ?>
                        <article>
                            <div>
                                <strong><?= $escape($label) ?></strong>
                                <span><?= $ok ? '정상' : '확인 필요' ?></span>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                    <form method="post" class="danger-form">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="cleanup-media" />
                        <button type="submit">미사용 이미지 정리</button>
                    </form>
                </section>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>콘텐츠 신고</h2></div>
                        <span><?= count($reports) ?>건</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($reports as $report): ?>
                        <article>
                            <div>
                                <strong><?= $escape($report['targetType']) ?> #<?= (int) $report['targetId'] ?></strong>
                                <span><?= $escape($report['reporterName'] ?? '알 수 없음') ?> · <?= $escape($report['reason']) ?> · <?= $escape($report['status']) ?></span>
                            </div>
                            <div>
                                <span><?= $escape($report['createdAt']) ?></span>
                                <?php if($report['status']==='open'): ?>
                                <form method="post">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                    <input type="hidden" name="report_id" value="<?= (int) $report['id'] ?>" />
                                    <button name="action" value="resolve-report" type="submit">처리 완료</button>
                                    <?php if(in_array($report['targetType'],['post','comment'],true)): ?>
                                    <button
                                        name="action"
                                        value="hide-report-target"
                                        type="submit"
                                        data-confirm="대상 콘텐츠를 숨기고 신고를 처리할까요?"
                                    >
                                        숨기고 처리
                                    </button>
                                    <?php endif; ?>
                                </form>
                                <?php endif; ?>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>감사 로그</h2></div>
                        <span><?= count($logs) ?>건</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($logs as $log): ?>
                        <article>
                            <div>
                                <strong><?= $escape($log['action']) ?></strong>
                                <span><?= $escape($log['userName'] ?? '시스템') ?> · <?= $escape($log['targetType']) ?> #<?= $escape($log['targetId']) ?> · <?= $escape($log['detail']) ?></span>
                            </div>
                            <div><span><?= $escape($log['createdAt']) ?></span></div>
                        </article>
                        <?php endforeach; ?>
                        <?php if($logs===[]): ?>
                        <div class="empty-posts">아직 기록된 작업이 없습니다.</div>
                        <?php endif; ?>
                    </div>
                </section>
            </main>
        </div>
    </body>
</html>
