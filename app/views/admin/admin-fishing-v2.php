<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
$spotId = max(0, (int) ($_GET['spot'] ?? 0));
$fishId = max(0, (int) ($_GET['fish'] ?? 0));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif (($_POST['action'] ?? '') === 'delete-fish') {
        namyu_delete_fish(max(0, (int) ($_POST['fish_id'] ?? 0)));
        namyu_redirect('/admin/fishing?saved=1');
    } elseif (($_POST['action'] ?? '') === 'delete-spot') {
        namyu_delete_fishing_spot(max(0, (int) ($_POST['spot_id'] ?? 0)));
        namyu_redirect('/admin/fishing?saved=1');
    } else {
        $fishAction = ($_POST['action'] ?? '') === 'fish';
        if ($fishAction && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploadedFishImage = namyu_store_uploaded_image($_FILES['image'] ?? null);
            if ($uploadedFishImage !== null) {
                $_POST['imagePath'] = $uploadedFishImage;
            }
        }
        $saved = $fishAction
            ? namyu_save_fish($_POST, max(0, (int) ($_POST['fish_id'] ?? 0)) ?: null)
            : namyu_save_fishing_spot($_POST, max(0, (int) ($_POST['spot_id'] ?? 0)) ?: null);
        if ($saved !== null) {
            namyu_redirect('/admin/fishing?' . ($fishAction ? 'fish=' . $saved : 'spot=' . $saved) . '&saved=1');
        }
        $error = '필수 입력값을 확인해 주세요.';
    }
}
$spots = namyu_fishing_spots(true);
$fish = namyu_fish_entries(0, true);
$items = namyu_items(true);
$spot = null;
$entry = null;
foreach ($spots as $row) {
    if ((int) $row['id'] === $spotId) {
        $spot = $row;
    }
}
foreach ($fish as $row) {
    if ((int) $row['id'] === $fishId) {
        $entry = $row;
    }
}
$isFish = $entry !== null || ($_GET['new'] ?? '') === 'fish';
$showDetail = $spotId > 0 || $fishId > 0 || isset($_GET['new']) || $_SERVER['REQUEST_METHOD'] === 'POST';
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>낚시 관리 · NAMYU KIT</title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/admin/admin-boards.css" />
        <link rel="stylesheet" href="/assets/css/admin/admin-board-pages.css" />
        <link rel="stylesheet" href="/assets/css/admin/admin-records.css" />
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
                        <p>낚시</p>
                        <h1>낚시 관리</h1>
                        <span>목록에서 낚시터·물고기를 선택해 상세 폼에서 수정합니다.</span>
                    </div>
                    <a class="back-link" href="/admin/fishing">&#47785;&#47197;</a>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">저장했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <div class="admin-record-layout admin-single-screen">
                    <?php if(!$showDetail): ?>
                    <section class="board-detail-section admin-record-list">
                        <div class="section-title">
                            <div>
                                <h2>낚시터 목록</h2>
                                <p>새 낚시터는 상세 폼에서 등록합니다.</p>
                            </div>
                            <a href="/admin/fishing?new=spot">새 낚시터</a>
                        </div>
                        <div class="admin-record-cards">
                            <?php foreach($spots as $row): ?>
                            <a class="admin-record-card<?= (int) $row['id'] === $spotId ? ' active' : '' ?>" href="/admin/fishing?spot=<?= (int) $row['id'] ?>">
                                <span class="admin-avatar">⌘</span>
                                <span>
                                    <strong><?= $escape($row['name']) ?></strong>
                                    <small>/<?= $escape($row['slug']) ?> · <?= $escape($row['status']) ?></small>
                                </span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                        <div class="section-title admin-subheading">
                            <div>
                                <h2>물고기 출현표</h2>
                                <p>낚시터별 확률과 보상을 관리합니다.</p>
                            </div>
                            <a href="/admin/fishing?new=fish">새 물고기</a>
                        </div>
                        <div class="admin-record-cards">
                            <?php foreach($fish as $row): ?>
                            <a class="admin-record-card<?= (int) $row['id'] === $fishId ? ' active' : '' ?>" href="/admin/fishing?fish=<?= (int) $row['id'] ?>">
                                <span class="admin-avatar">◈</span>
                                <span>
                                    <strong><?= $escape($row['name']) ?></strong>
                                    <small><?= $escape($row['spotName']) ?> · 가중치 <?= (int) $row['probability'] ?> · <?= $escape($row['status']) ?></small>
                                </span>
                            </a>
                            <?php endforeach; ?>
                        </div>
                    </section>
                    <?php endif; ?>
                    <?php if($showDetail): ?>
                    <aside class="board-detail-section admin-record-detail">
                        <div class="section-title">
                            <div>
                                <p><?= $isFish ? 'FISH DETAIL' : 'SPOT DETAIL' ?></p>
                                <h2><?= $isFish ? ($entry === null ? '새 물고기' : '물고기 수정') : ($spot === null ? '새 낚시터' : '낚시터 수정') ?></h2>
                            </div>
                            <?php if($spot!==null||$entry!==null): ?>
                            <a href="/admin/fishing">×</a>
                            <?php endif; ?>
                        </div>
                        <form method="post" class="settings-form admin-detail-form" enctype="multipart/form-data">
                            <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                            <?php if($isFish): ?>
                            <input type="hidden" name="action" value="fish" />
                            <input type="hidden" name="fish_id" value="<?= (int) ($entry['id'] ?? 0) ?>" />
                            <label>
                                낚시터
                                <select name="spotId" required>
                                    <?php foreach($spots as $row): ?>
                                    <option value="<?= (int) $row['id'] ?>" <?= (int) ($entry['spotId'] ?? 0) === (int) $row['id'] ? ' selected' : '' ?>><?= $escape($row['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                이름
                                <input name="name" maxlength="120" required value="<?= $escape($entry['name'] ?? '') ?>" />
                            </label>
                            <div class="field-grid">
                                <label>
                                    가중치
                                    <input
                                        type="number"
                                        name="probability"
                                        min="1"
                                        max="10000"
                                        value="<?= (int) ($entry['probability'] ?? 100) ?>"
                                    />
                                </label>
                                <label>
                                    상태
                                    <select name="status">
                                        <?php foreach(['published'=>'공개','draft'=>'초안','hidden'=>'숨김'] as $value=>$label): ?>
                                        <option value="<?= $value ?>" <?= ($entry['status'] ?? 'published') === $value ? ' selected' : '' ?>><?= $label ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                            </div>
                            <label>
                                보상 아이템
                                <select name="itemId">
                                    <option value="0">없음</option>
                                    <?php foreach($items as $item): ?>
                                    <option value="<?= (int) $item['id'] ?>" <?= (int) ($entry['itemId'] ?? 0) === (int) $item['id'] ? ' selected' : '' ?>><?= $escape($item['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                보상 재화
                                <input type="number" name="rewardCurrency" min="0" max="1000000" value="<?= (int) ($entry['rewardCurrency'] ?? 0) ?>" />
                            </label>
                            <input type="hidden" name="imagePath" value="<?= $escape($entry['imagePath'] ?? '') ?>" />
                            <label>
                                물고기 이미지
                                <?php if(($entry['imagePath']??'')!==''): ?>
                                <img class="admin-image-preview" src="<?= $escape($entry['imagePath']) ?>" alt="" />
                                <?php endif; ?>
                                <input type="file" name="image" accept="image/png,image/jpeg,image/webp,image/gif" />
                            </label>
                            <label>
                                설명
                                <textarea name="description" rows="6"><?= $escape($entry['description'] ?? '') ?></textarea>
                            </label>
                            <button type="submit">물고기 저장</button>
                            <?php if($entry!==null): ?>
                            <button type="submit" formnovalidate name="action" value="delete-fish" class="danger" onclick="return confirm('이 물고기를 삭제할까요?');">물고기 삭제</button>
                            <?php endif; ?>
                            <?php else: ?>
                            <input type="hidden" name="spot_id" value="<?= (int) ($spot['id'] ?? 0) ?>" />
                            <label>
                                이름
                                <input name="name" maxlength="120" required value="<?= $escape($spot['name'] ?? '') ?>" />
                            </label>
                            <label>
                                낚시 성공 확률 (%)
                                <input type="number" name="successRate" min="0" max="100" value="<?= (int) ($spot['successRate'] ?? 70) ?>" />
                                <small>성공 시 가중치로 물고기가 결정되고, 실패하면 놓칩니다.</small>
                            </label>
                            <label>
                                상태
                                <select name="status">
                                    <?php foreach(['published'=>'공개','draft'=>'초안','hidden'=>'숨김'] as $value=>$label): ?>
                                    <option value="<?= $value ?>" <?= ($spot['status'] ?? 'published') === $value ? ' selected' : '' ?>><?= $label ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                설명
                                <textarea name="description" rows="8"><?= $escape($spot['description'] ?? '') ?></textarea>
                            </label>
                            <button type="submit">낚시터 저장</button>
                            <?php if($spot!==null): ?>
                            <button type="submit" formnovalidate name="action" value="delete-spot" class="danger" onclick="return confirm('이 낚시터와 소속 물고기가 모두 삭제됩니다. 계속할까요?');">낚시터 삭제</button>
                            <?php endif; ?>
                            <?php endif; ?>
                        </form>
                    </aside>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </body>
</html>
