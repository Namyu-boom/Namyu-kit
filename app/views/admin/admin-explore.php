<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$editId = max(0, (int) ($_GET['edit'] ?? 0));
$regions = namyu_explore_regions(true);
$editing = null;
foreach ($regions as $r) {
    if ((int) $r['id'] === $editId) {
        $editing = $r;
    }
}
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } elseif (($_POST['action'] ?? 'save') === 'delete') {
        namyu_delete_explore_region(max(0, (int) ($_POST['region_id'] ?? 0)));
        namyu_redirect('/admin/explore?saved=1');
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
            $saved = namyu_save_explore_region($_POST, max(0, (int) ($_POST['region_id'] ?? 0)) ?: null);
            if ($saved !== null) {
                namyu_redirect('/admin/explore?saved=1');
            }
            $error = '입력한 이름과 내용을 확인해 주세요.';
        }
    }
}
$regions = namyu_explore_regions(true);
$items = namyu_items(true);
$showForm =
    $editId > 0 ||
    isset($_GET['new']) ||
    ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? 'save') !== 'delete');
if ($editId > 0 && $editing === null) {
    http_response_code(404);
    require __DIR__ . '/../partials/not-found.php';
    return;
}
if ($error !== '' && $showForm) {
    $editing = array_replace($editing ?? [], $_POST);
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>탐색 관리 · NAMYU KIT</title>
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
                        <p>탐색</p>
                        <h1>탐색 관리</h1>
                        <span>지역, 조건, 보상을 관리합니다.</span>
                    </div>
                    <a href="/explore" target="_blank" rel="noopener">탐색 보기 ↗</a>
                    <nav class="board-local-nav">
                        <a href="/admin/explore">&#47785;&#47197;</a>
                        <a href="/admin/explore?new=1">&#52628;&#44032;</a>
                    </nav>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">저장했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <?php if($showForm): ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2><?= $editing === null ? '지역 등록' : '지역 수정' ?></h2></div>
                    </div>
                    <form method="post" class="settings-form board-detail-form" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="region_id" value="<?= (int) ($editing['id'] ?? 0) ?>" />
                        <div class="field-grid">
                            <label>
                                이름
                                <input name="name" maxlength="120" required value="<?= $escape($editing['name'] ?? '') ?>" />
                            </label>
                            <label>
                                상태
                                <select name="status">
                                    <option value="published" <?= ($editing['status'] ?? 'published') === 'published' ? ' selected' : '' ?>>공개</option>
                                    <option value="draft" <?= ($editing['status'] ?? '') === 'draft' ? ' selected' : '' ?>>초안</option>
                                    <option value="hidden" <?= ($editing['status'] ?? '') === 'hidden' ? ' selected' : '' ?>>숨김</option>
                                </select>
                            </label>
                            <label>
                                보상 아이템
                                <select name="rewardItemId">
                                    <option value="0">없음</option>
                                    <?php foreach($items as $item): ?>
                                    <option value="<?= (int) $item['id'] ?>" <?= (int) ($editing['rewardItemId'] ?? 0) === (int) $item['id'] ? ' selected' : '' ?>><?= $escape($item['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                보상 수량
                                <input type="number" name="rewardQuantity" min="0" max="999" value="<?= (int) ($editing['rewardQuantity'] ?? 0) ?>" />
                            </label>
                            <label>
                                보상 재화
                                <input type="number" name="rewardCurrency" min="0" max="1000000" value="<?= (int) ($editing['rewardCurrency'] ?? 0) ?>" />
                            </label>
                            <label class="full">
                                조건
                                <input name="requirement" maxlength="255" value="<?= $escape($editing['requirement'] ?? '') ?>" />
                            </label>
                            <input type="hidden" name="imagePath" value="<?= $escape($editing['imagePath'] ?? '') ?>" />
                            <label class="full">
                                이미지 첨부
                                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" />
                            </label>
                            <label class="full">
                                설명
                                <textarea name="description" rows="8"><?= $escape($editing['description'] ?? '') ?></textarea>
                            </label>
                        </div>
                        <div class="save-bar">
                            <a href="/admin/explore">새 지역</a>
                            <button type="submit">저장</button>
                        </div>
                    </form>
                </section>
                <?php endif; ?>
                <?php if(!$showForm): ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>지역 목록</h2></div>
                        <span><?= count($regions) ?>개</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($regions as $region): ?>
                        <article>
                            <div>
                                <strong><?= $escape($region['name']) ?></strong>
                                <span><?= $escape($region['status']) ?> · 보상 <?= $escape($region['rewardName'] ?? '없음') ?> <?= (int) $region['rewardQuantity'] ?> · 재화 <?= (int) ($region['rewardCurrency'] ?? 0) ?></span>
                            </div>
                            <div class="row-actions">
                                <a href="/admin/explore?edit=<?= (int) $region['id'] ?>">수정</a>
                                <form method="post" onsubmit="return confirm('이 지역을 삭제할까요?');">
                                    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                                    <input type="hidden" name="action" value="delete" />
                                    <input type="hidden" name="region_id" value="<?= (int) $region['id'] ?>" />
                                    <button type="submit">삭제</button>
                                </form>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
                <?php endif; ?>
            </main>
        </div>
    </body>
</html>
