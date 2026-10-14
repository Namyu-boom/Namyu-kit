<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$user = namyu_current_user();
$error = '';
$success = ($_GET['completed'] ?? '') === '1' ? '탐색을 완료하고 보상을 지급했습니다.' : '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($user === null) {
        namyu_redirect('/login?next=/explore');
    } elseif (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다. 다시 시도해 주세요.';
    } elseif (namyu_run_explore((int) $user['id'], max(0, (int) ($_POST['region_id'] ?? 0)))) {
        namyu_redirect('/explore?completed=1');
    } else {
        $error = '지역 상태를 확인하거나 3초 뒤 다시 시도해 주세요.';
    }
}
$regions = namyu_explore_regions(false);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>탐색 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261014-21" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261014-21" />
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/explore" aria-current="page">탐색</a>
                <a href="/inventory">인벤토리</a>
                <a href="/shop">상점</a>
            </nav>
            <a href="/mypage">마이페이지</a>
        </header>
        <main class="notice-shell">
            <header class="notice-heading">
                <p>탐색</p>
                <h1>탐색</h1>
                <span>지역을 선택해 보상을 획득합니다.</span>
            </header>
            <?php if($success!==''): ?>
            <p class="board-form-success" role="status"><?= $escape($success) ?></p>
            <?php endif; ?>
            <?php if($error!==''): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <div class="public-gallery-list">
                <?php foreach($regions as $region): ?>
                <article>
                    <?php if(($region['imagePath']??'')!==''): ?>
                    <img src="<?= $escape($region['imagePath']) ?>" alt="" />
                    <?php else: ?>
                    <span class="gallery-placeholder">탐색 지역</span>
                    <?php endif; ?>
                    <strong><?= $escape($region['name']) ?></strong>
                    <small><?= $escape($region['description']) ?></small>
                    <small>조건: <?= $escape($region['requirement'] ?: '없음') ?> · 보상: <?= $escape($region['rewardName'] ?? '없음') ?> <?= (int) $region['rewardQuantity'] ?></small>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="region_id" value="<?= (int) $region['id'] ?>" />
                        <button type="submit">탐색하기</button>
                    </form>
                </article>
                <?php endforeach; ?>
                <?php if($regions===[]): ?>
                <p class="notice-empty">공개된 탐색 지역이 없습니다.</p>
                <?php endif; ?>
            </div>
        </main>
    </body>
</html>
