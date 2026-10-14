<?php
declare(strict_types=1);
if (!namyu_is_admin()) {
    namyu_redirect('/admin');
}
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } else {
        if (($_POST['action'] ?? '') === 'fish') {
            $saved = namyu_save_fish($_POST, max(0, (int) ($_POST['fish_id'] ?? 0)) ?: null);
        } else {
            $saved = namyu_save_fishing_spot($_POST, max(0, (int) ($_POST['spot_id'] ?? 0)) ?: null);
        }
        if ($saved !== null) {
            namyu_redirect('/admin/fishing?saved=1');
        }
        $error = '입력값을 확인해 주세요.';
    }
}
$spots = namyu_fishing_spots(true);
$fish = namyu_fish_entries(0, true);
$items = namyu_items(true);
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
                        <span>낚시터, 물고기, 확률표와 보상 아이템을 관리합니다.</span>
                    </div>
                    <a href="/fishing" target="_blank" rel="noopener">낚시 보기 ↗</a>
                </header>
                <?php if(($_GET['saved']??'')==='1'): ?>
                <div class="admin-alert success">저장했습니다.</div>
                <?php endif; ?>
                <?php if($error!==''): ?>
                <div class="admin-alert error"><?= $escape($error) ?></div>
                <?php endif; ?>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>낚시터</h2></div>
                    </div>
                    <form method="post" class="settings-form board-detail-form">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <div class="field-grid">
                            <label>
                                주소
                                <input name="slug" pattern="[a-z0-9][a-z0-9-]{1,78}" required />
                            </label>
                            <label>
                                이름
                                <input name="name" maxlength="120" required />
                            </label>
                            <label>
                                상태
                                <select name="status">
                                    <option value="published">공개</option>
                                    <option value="draft">초안</option>
                                    <option value="hidden">숨김</option>
                                </select>
                            </label>
                            <label class="full">
                                설명
                                <textarea name="description" rows="5"></textarea>
                            </label>
                        </div>
                        <div class="save-bar"><button type="submit">낚시터 저장</button></div>
                    </form>
                </section>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>물고기와 확률</h2></div>
                    </div>
                    <form method="post" class="settings-form board-detail-form">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="action" value="fish" />
                        <div class="field-grid">
                            <label>
                                낚시터
                                <select name="spotId">
                                    <?php foreach($spots as $spot): ?>
                                    <option value="<?= (int) $spot['id'] ?>"><?= $escape($spot['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                이름
                                <input name="name" maxlength="120" required />
                            </label>
                            <label>
                                확률 가중치
                                <input type="number" name="probability" min="1" max="10000" value="100" />
                            </label>
                            <label>
                                획득 아이템
                                <select name="itemId">
                                    <option value="0">없음</option>
                                    <?php foreach($items as $item): ?>
                                    <option value="<?= (int) $item['id'] ?>"><?= $escape($item['name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                상태
                                <select name="status">
                                    <option value="published">공개</option>
                                    <option value="draft">초안</option>
                                    <option value="hidden">숨김</option>
                                </select>
                            </label>
                            <label class="full">
                                설명
                                <textarea name="description" rows="4"></textarea>
                            </label>
                        </div>
                        <div class="save-bar"><button type="submit">물고기 저장</button></div>
                    </form>
                </section>
                <section class="board-detail-section">
                    <div class="section-title">
                        <div><h2>확률표</h2></div>
                        <span><?= count($fish) ?>종</span>
                    </div>
                    <div class="board-post-list">
                        <?php foreach($fish as $row): ?>
                        <article>
                            <div>
                                <strong><?= $escape($row['name']) ?></strong>
                                <span><?= $escape($row['spotName']) ?> · 가중치 <?= (int) $row['probability'] ?> · <?= $escape($row['itemName'] ?? '보상 없음') ?></span>
                            </div>
                        </article>
                        <?php endforeach; ?>
                    </div>
                </section>
            </main>
        </div>
    </body>
</html>
