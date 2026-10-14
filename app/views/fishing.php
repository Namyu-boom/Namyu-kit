<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$user = namyu_current_user();
$caught = $_SESSION['fishing_result'] ?? null;
unset($_SESSION['fishing_result']);
$error = '';
$collection = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($user === null) {
        namyu_redirect('/login?next=/fishing');
    } elseif (!namyu_verify_csrf()) {
        $error = '요청이 만료되었습니다.';
    } else {
        $caught = namyu_run_fishing((int) $user['id'], max(0, (int) ($_POST['spot_id'] ?? 0)));
        if ($caught === null) {
            $error = '낚시터 상태를 확인하거나 3초 뒤 다시 시도해 주세요.';
        } else {
            $_SESSION['fishing_result'] = $caught;
            namyu_redirect('/fishing');
        }
    }
}
if ($user !== null) {
    $collection = namyu_fishing_collection((int) $user['id']);
}
$spots = namyu_fishing_spots(false);
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>낚시 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/base.css?v=20261014-11" />
        <link rel="stylesheet" href="/assets/css/published-page.css?v=20261014-11" />
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/fishing" aria-current="page">낚시</a>
                <a href="/inventory">인벤토리</a>
                <a href="/shop">상점</a>
            </nav>
            <a href="/mypage">마이페이지</a>
        </header>
        <main class="notice-shell">
            <header class="notice-heading">
                <p>낚시</p>
                <h1>낚시</h1>
                <span>낚시터를 선택해 도감을 채웁니다.</span>
            </header>
            <?php if($caught!==null): ?>
            <p class="board-form-success" role="status"><?= $escape($caught['name']) ?>을(를) 낚았습니다.</p>
            <?php endif; ?>
            <?php if($error!==''): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <div class="public-gallery-list">
                <?php foreach($spots as $spot): ?>
                <article>
                    <span class="gallery-placeholder">낚시터</span>
                    <strong><?= $escape($spot['name']) ?></strong>
                    <small><?= $escape($spot['description']) ?></small>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="spot_id" value="<?= (int) $spot['id'] ?>" />
                        <button type="submit">낚시하기</button>
                    </form>
                </article>
                <?php endforeach; ?>
                <?php if($spots===[]): ?>
                <p class="notice-empty">공개된 낚시터가 없습니다.</p>
                <?php endif; ?>
            </div>
            <section>
                <h2>내 도감</h2>
                <div class="notice-list">
                    <?php foreach($collection as $fish): ?>
                    <a href="/fishing#collection">
                        <strong><?= $escape($fish['name']) ?></strong>
                        <time><?= $escape($fish['spotName']) ?> · <?= $escape($fish['itemName'] ?? '') ?></time>
                    </a>
                    <?php endforeach; ?>
                    <?php if($collection===[]): ?>
                    <p class="notice-empty">아직 낚은 물고기가 없습니다.</p>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </body>
</html>
