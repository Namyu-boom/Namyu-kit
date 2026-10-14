<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$pages = namyu_editable_pages();
$pageKey = namyu_page_key((string) ($_GET['page'] ?? ($_POST['page_key'] ?? 'home')));
$meta = $pages[$pageKey] ?? ['label' => $pageKey];
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif (
        ($_POST['action'] ?? '') === 'restore' &&
        namyu_restore_page_revision($pageKey, max(0, (int) ($_POST['revision_id'] ?? 0)))
    ) {
        namyu_redirect('/admin/page-revisions?page=' . rawurlencode($pageKey) . '&restored=1');
    } else {
        $error = '선택한 이력을 복원하지 못했습니다.';
    }
}
$revisions = namyu_page_revisions($pageKey);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>페이지 이력 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-boards.css" />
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
                        <p>페이지 변경 기록</p>
                        <h1><?= $escape($meta['label'] ?? $pageKey) ?> 이력</h1>
                        <span>현재 저장 전의 캔버스 구성을 자동 보관합니다.</span>
                    </div>
                    <a href="/admin/pages/?page=<?= $escape($pageKey) ?>">편집기로 돌아가기</a>
                </header>
                <?php if(($_GET['restored']??'')==='1'): ?>
                <div class="admin-alert success">
                    선택한 시점으로 복원했습니다. 복원 전 문서도 새 이력으로 보관되었습니다.
                </div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <section class="board-detail-section">
                    <form method="get" class="board-search-form">
                        <label>
                            페이지
                            <select name="page">
                                <?php foreach($pages as $key=>$item): ?>
                                <option value="<?= $escape($key) ?>" <?= $key === $pageKey ? ' selected' : '' ?>><?= $escape($item['label'] ?? $key) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <button type="submit">이력 보기</button>
                    </form>
                </section>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div>
                            <h2>저장 이력</h2>
                            <p>복원하면 현재 문서가 새 이력으로 남으므로 다시 되돌릴 수 있습니다.</p>
                        </div>
                        <span><?= count($revisions) ?>건</span>
                    </div>
                    <?php if($revisions===[]): ?>
                    <p class="empty-posts">
                        아직 복원할 이전 이력이 없습니다. 편집기를 저장하면 다음 저장부터 자동 보관됩니다.
                    </p>
                    <?php else: ?>
                    <div class="board-post-list">
                        <?php foreach($revisions as $revision): ?>
                        <article>
                            <div>
                                <strong>이력 #<?= (int) $revision['id'] ?></strong>
                                <span><?= $escape($revision['userName'] ?? '시스템') ?> · <?= $escape($revision['createdAt']) ?></span>
                            </div>
                            <form
                                method="post"
                                data-confirm="이 시점으로 복원할까요? 현재 문서는 별도 이력으로 보관됩니다."
                            >
                                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                <input type="hidden" name="page_key" value="<?= $escape($pageKey) ?>" />
                                <input type="hidden" name="revision_id" value="<?= (int) $revision['id'] ?>" />
                                <button name="action" value="restore" type="submit">이 시점 복원</button>
                            </form>
                        </article>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </section>
            </main>
        </div>
    </body>
</html>
