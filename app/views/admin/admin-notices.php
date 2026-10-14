<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$editId = max(0, (int) ($_GET['edit'] ?? 0));
$editing = $editId > 0 ? namyu_notice($editId) : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        $notices = namyu_notices();
        if ($action === 'delete') {
            $id = max(0, (int) ($_POST['id'] ?? 0));
            $notices = array_values(
                array_filter($notices, static fn(array $item): bool => (int) ($item['id'] ?? 0) !== $id),
            );
            if (namyu_save_notices($notices)) {
                namyu_redirect('/admin/notices?saved=1');
            }
            $error = '공지를 삭제하지 못했습니다.';
        } elseif ($action === 'save') {
            $id = max(0, (int) ($_POST['id'] ?? 0));
            $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 120);
            $content = mb_substr(trim((string) ($_POST['content'] ?? '')), 0, 10000);
            $pinned = isset($_POST['pinned']);
            if ($title === '' || $content === '') {
                $error = '제목과 내용을 입력해 주세요.';
            } else {
                $now = date('Y-m-d H:i:s');
                $found = false;
                foreach ($notices as &$item) {
                    if ((int) ($item['id'] ?? 0) !== $id) {
                        continue;
                    }
                    $item['title'] = $title;
                    $item['content'] = $content;
                    $item['pinned'] = $pinned;
                    $item['updatedAt'] = $now;
                    $found = true;
                    break;
                }
                unset($item);
                if (!$found) {
                    $ids = array_map(static fn(array $item): int => (int) ($item['id'] ?? 0), $notices);
                    $id = max([0, ...$ids]) + 1;
                    $notices[] = [
                        'id' => $id,
                        'title' => $title,
                        'content' => $content,
                        'pinned' => $pinned,
                        'createdAt' => $now,
                        'updatedAt' => $now,
                    ];
                }
                if (namyu_save_notices($notices)) {
                    namyu_redirect('/admin/notices?saved=1');
                }
                $error = '공지를 저장하지 못했습니다.';
            }
        }
    }
}
$showForm =
    $editId > 0 ||
    isset($_GET['new']) ||
    ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') !== 'delete');
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>공지 관리 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
    </head>
    <body class="admin-page">
        <div class="admin-layout">
            <aside>
                <a class="admin-brand" href="/home">NAMYU KIT</a>
                <nav>
                    <a href="/admin">◈ 디자인</a>
                    <a href="/admin/pages">▤ 페이지</a>
                    <a class="active" href="/admin/notices">▦ 공지사항</a>
                </nav>
            </aside>
            <main>
                <header>
                    <div>
                        <p>공지사항</p>
                        <h1>공지사항 관리</h1>
                    </div>
                    <a href="/board/notice" target="_blank" rel="noopener">공지 보기 ↗</a>
                    <nav>
                        <a href="/admin/notices">&#47785;&#47197;</a>
                        <a href="/admin/notices?new=1">&#52628;&#44032;</a>
                    </nav>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">저장했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <div class="notice-admin-grid">
                    <?php if($showForm): ?>
                    <section>
                        <h2><?= $editing === null ? '공지 작성' : '공지 수정' ?></h2>
                        <form class="settings-form" method="post">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <input type="hidden" name="action" value="save" />
                            <input type="hidden" name="id" value="<?= (int) ($editing['id'] ?? 0) ?>" />
                            <label>
                                제목
                                <input name="title" maxlength="120" required value="<?= $escape($editing['title'] ?? '') ?>" />
                            </label>
                            <label>
                                내용
                                <textarea name="content" maxlength="10000" rows="14" required>
<?= $escape($editing['content'] ?? '') ?></textarea>
                            </label>
                            <label>
                                <input type="checkbox" name="pinned" value="1" <?= $editing['pinned'] ?? false ? ' checked' : '' ?> />
                                목록 위에 고정
                            </label>
                            <div class="save-bar">
                                <a href="/admin/notices">새 공지</a>
                                <button type="submit">저장</button>
                            </div>
                        </form>
                    </section>
                    <?php endif; ?>
                    <?php if(!$showForm): ?>
                    <section>
                        <h2>등록된 공지</h2>
                        <div class="admin-notice-list">
                            <?php foreach(namyu_notices() as $item): ?>
                            <article>
                                <div>
                                    <?php if(($item['pinned']??false)===true): ?>
                                    <small>고정</small>
                                    <?php endif; ?>
                                    <strong><?= $escape($item['title'] ?? '') ?></strong>
                                    <time><?= $escape(substr((string) ($item['updatedAt'] ?? ''), 0, 10)) ?></time>
                                </div>
                                <div>
                                    <a href="/admin/notices?edit=<?= (int) ($item['id'] ?? 0) ?>">수정</a>
                                    <form method="post" data-confirm="이 공지를 삭제할까요?">
                                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                        <input type="hidden" name="action" value="delete" />
                                        <input type="hidden" name="id" value="<?= (int) ($item['id'] ?? 0) ?>" />
                                        <button type="submit">삭제</button>
                                    </form>
                                </div>
                            </article>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </body>
</html>
