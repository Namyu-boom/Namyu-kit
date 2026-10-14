<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$editId = max(0, (int) ($_GET['edit'] ?? 0));
$editing = $editId > 0 ? namyu_item($editId, true) : null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } else {
        $action = (string) ($_POST['action'] ?? 'save');
        if ($action === 'delete') {
            if (namyu_delete_item(max(0, (int) $_POST['item_id']))) {
                namyu_redirect('/admin/items?saved=1');
            } else {
                $error = '삭제하지 못했습니다.';
            }
        } else {
            if (($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $image = namyu_store_uploaded_image($_FILES['image'] ?? null);
                if ($image === null) {
                    $error = '이미지는 100MB 이하의 PNG, JPEG, WebP, GIF 파일만 올릴 수 있습니다.';
                } else {
                    $_POST['imagePath'] = $image;
                }
            }
            if ($error === '') {
                $saved = namyu_save_item($_POST, max(0, (int) ($_POST['item_id'] ?? 0)) ?: null);
                if ($saved !== null) {
                    namyu_redirect('/admin/items?saved=1');
                }
                $error = '주소와 이름을 확인해 주세요.';
            }
        }
    }
}
$items = namyu_items(true);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>아이템·상점 · NAMYU KIT</title>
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
                        <p>아이템</p>
                        <h1>아이템·상점</h1>
                        <span>아이템, 가격, 판매 상태를 관리합니다.</span>
                    </div>
                    <a href="/shop" target="_blank" rel="noopener">상점 보기 ↗</a>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">저장했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2><?= $editing === null ? '아이템 등록' : '아이템 수정' ?></h2></div>
                    </div>
                    <form method="post" class="settings-form board-detail-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="item_id" value="<?= (int) ($editing['id'] ?? 0) ?>" />
                        <div class="field-grid">
                            <label>
                                주소
                                <input name="slug" pattern="[a-z0-9][a-z0-9-]{1,78}" required value="<?= $escape($editing['slug'] ?? '') ?>" />
                            </label>
                            <label>
                                이름
                                <input name="name" maxlength="120" required value="<?= $escape($editing['name'] ?? '') ?>" />
                            </label>
                            <label>
                                유형
                                <input name="type" maxlength="40" value="<?= $escape($editing['type'] ?? 'etc') ?>" />
                            </label>
                            <label>
                                가격
                                <input type="number" name="price" min="0" value="<?= (int) ($editing['price'] ?? 0) ?>" />
                            </label>
                            <label>
                                상태
                                <select name="status">
                                    <option value="published" <?= ($editing['status'] ?? 'published') === 'published' ? ' selected' : '' ?>>공개</option>
                                    <option value="draft" <?= ($editing['status'] ?? '') === 'draft' ? ' selected' : '' ?>>초안</option>
                                    <option value="hidden" <?= ($editing['status'] ?? '') === 'hidden' ? ' selected' : '' ?>>숨김</option>
                                </select>
                            </label>
                            <input type="hidden" name="imagePath" value="<?= $escape($editing['imagePath'] ?? '') ?>" />
                            <label class="full">
                                이미지 첨부
                                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" />
                            </label>
                            <label class="full">
                                설명
                                <textarea name="description" rows="6"><?= $escape($editing['description'] ?? '') ?></textarea>
                            </label>
                        </div>
                        <div class="save-bar">
                            <a href="/admin/items">새 아이템</a>
                            <button type="submit">저장</button>
                        </div>
                    </form>
                </section>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>아이템 목록</h2></div>
                        <span><?= count($items) ?>개</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($items as $item): ?>
                        <article>
                            <div>
                                <strong><?= $escape($item['name']) ?></strong>
                                <span><?= $escape($item['type']) ?> · <?= (int) $item['price'] ?> · <?= $escape($item['status']) ?></span>
                            </div>
                            <div>
                                <a href="/admin/items?edit=<?= (int) $item['id'] ?>">수정</a>
                                <form method="post" data-confirm="삭제할까요?" enctype="multipart/form-data">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                    <input type="hidden" name="action" value="delete" />
                                    <input type="hidden" name="item_id" value="<?= (int) $item['id'] ?>" />
                                    <button type="submit">삭제</button>
                                </form>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            </main>
        </div>
    </body>
</html>
