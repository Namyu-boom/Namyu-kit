<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $v): string => namyu_escape($v);
$error = '';
$id = (int) ($_GET['edit'] ?? 0);
$isForm = isset($_GET['new']) || $id > 0;
$selected = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        if (namyu_delete_item_category((int) $_POST['id'])) {
            namyu_redirect('/admin/item-categories');
        }
        $error = '아이템이 연결된 카테고리는 삭제할 수 없습니다.';
    } else {
        if (namyu_save_item_category($_POST, (int) ($_POST['id'] ?? 0) ?: null)) {
            namyu_redirect('/admin/item-categories?saved=1');
        }
        $error = '중복 이름이나 배치된 가구의 유형을 확인해 주세요.';
        $isForm = true;
    }
}
$categories = namyu_item_categories();
foreach ($categories as $row) {
    if ((int) $row['id'] === $id) {
        $selected = $row;
    }
}
if ($id && !$selected) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    return;
}
if ($error !== '' && $isForm) {
    $selected = array_replace($selected ?? [], $_POST);
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>카테고리 관리</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css" />
    </head>
    <body class="admin-page">
        <div class="admin-layout">
            <aside><nav></nav></aside>
            <main>
                <header>
                    <h1><?= $isForm ? '카테고리 편집' : '아이템 카테고리' ?></h1>
                    <nav>
                        <a href="/admin/items">아이템 목록</a>
                        <a href="/admin/item-categories">카테고리 목록</a>
                        <a href="/admin/item-categories?new=1">카테고리 추가</a>
                    </nav>
                </header>
                <?php if($error): ?>
                <p class="admin-alert error"><?= $escape($error) ?></p>
                <?php endif; ?>
                <?php if($isForm): ?>
                <form method="post" class="settings-form">
                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                    <input type="hidden" name="id" value="<?= $id ?>" />
                    <label>
                        카테고리 이름
                        <input name="name" required maxlength="80" value="<?= $escape($selected['name'] ?? '') ?>" />
                    </label>
                    <label>
                        유형
                        <select name="kind">
                            <option value="general">일반 아이템</option>
                            <option value="furniture" <?= ($selected['kind'] ?? '') === 'furniture' ? ' selected' : '' ?>>가구 · 마이룸에 배치 가능</option>
                        </select>
                    </label>
                    <label>
                        표시 순서
                        <input name="sortOrder" type="number" min="0" max="999" value="<?= (int) ($selected['sortOrder'] ?? 0) ?>" />
                    </label>
                    <button>저장</button>
                </form>
                <?php else: ?>
                <section class="board-detail-section">
                    <div class="board-post-list">
                        <?php foreach($categories as $category): ?>
                        <article>
                            <div>
                                <strong><?= $escape($category['name']) ?></strong>
                                <span><?= $category['kind'] === 'furniture' ? '가구' : '일반' ?></span>
                            </div>
                            <a href="/admin/item-categories?edit=<?= (int) $category['id'] ?>">수정</a>
                            <form method="post" data-confirm="카테고리를 삭제할까요?">
                                <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                <input type="hidden" name="action" value="delete" />
                                <input type="hidden" name="id" value="<?= (int) $category['id'] ?>" />
                                <button>삭제</button>
                            </form>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>
            </main>
        </div>
    </body>
</html>
