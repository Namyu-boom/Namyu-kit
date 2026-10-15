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
        $newIcon=null;
        if(($_FILES['icon']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){$newIcon=namyu_store_uploaded_image($_FILES['icon']);if($newIcon===null)$error='지역 아이콘 이미지 파일을 확인해 주세요.';}
        if(!namyu_valid_numeric_fields(['size'=>$_POST['iconSize']??32],['size'=>[16,160]]))$error='아이콘 크기는 16~160px로 입력해 주세요.';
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
                $existingIcon=namyu_adventure_config()['map']['icons'][$saved]??[];
                namyu_save_region_icon($saved,isset($_POST['remove_icon'])?'':($newIcon??$existingIcon['image']??''),(int)($_POST['iconSize']??$existingIcon['size']??32));
                namyu_redirect('/admin/adventure?tab=outcomes&region='.$saved.'&saved=1');
            }
            $error = '입력한 이름과 내용을 확인해 주세요.';
        }
    }
}
$regions = namyu_explore_regions(true);
$items = namyu_items(true);
$editingIcon=namyu_adventure_config()['map']['icons'][$editId]??[];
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
                        <p>탐색</p>
                        <h1>탐색 관리</h1>
                        <a href="/admin/adventure">조사 지점 · 조합법 · 몬스터 관리</a>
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
                            <p class="full">지역에는 이름·이미지를 설정합니다. 보상과 조우는 지역에 연결된 탐색 결과마다 설정합니다.<?php if($editId>0): ?> <a href="/admin/adventure?tab=outcomes&amp;region=<?= $editId ?>">이 지역의 탐색 결과 관리 →</a><?php else: ?> 지역을 저장한 뒤 결과를 등록해 주세요.<?php endif; ?></p>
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
                            <input type="hidden" name="rewardItemId" value="<?= (int)($editing['rewardItemId']??0) ?>"><input type="hidden" name="rewardQuantity" value="<?= (int)($editing['rewardQuantity']??0) ?>"><input type="hidden" name="rewardCurrency" value="<?= (int)($editing['rewardCurrency']??0) ?>"><input type="hidden" name="requirement" value="<?= $escape($editing['requirement']??'') ?>">
                            <input type="hidden" name="imagePath" value="<?= $escape($editing['imagePath'] ?? '') ?>" />
                            <label class="full">
                                이미지 첨부
                                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" />
                            </label>
                            <label>지역 아이콘 이미지<input type="file" name="icon" accept="image/png,image/jpeg,image/webp,image/gif"></label>
                            <label>지도 아이콘 크기 (px)<input name="iconSize" type="number" min="16" max="160" step="1" value="<?= (int)($editingIcon['size']??32) ?>" required></label>
                            <?php if(!empty($editingIcon['image'])): ?><div><img src="<?= $escape($editingIcon['image']) ?>" width="48" height="48" alt="현재 지역 아이콘"><label><input type="checkbox" name="remove_icon">아이콘 삭제</label></div><?php endif; ?>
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
                                <span><?= $escape($region['status']) ?> · 연결된 탐색 결과 <?= count(array_filter(namyu_adventure_config()['outcomes']??[],static fn($entry)=>(int)$entry['region']===(int)$region['id'])) ?>개</span>
                            </div>
                            <div class="row-actions">
                                <a href="/admin/adventure?tab=outcomes&amp;region=<?= (int)$region['id'] ?>">탐색 결과 관리</a>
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
