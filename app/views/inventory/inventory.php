<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$user = namyu_current_user();
if ($user === null) {
    namyu_redirect('/login?next=/inventory');
}
$items = namyu_inventory((int) $user['id']);
$balance = namyu_wallet((int) $user['id']);
$currencyName = namyu_currency_name();
$categories = namyu_item_categories();
$categoryFilter = max(0, (int) ($_GET['category'] ?? 0));
if ($categoryFilter) {
    $items = array_values(
        array_filter($items, static fn(array $row): bool => (int) ($row['categoryId'] ?? 0) === $categoryFilter),
    );
}
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>인벤토리 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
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
                <a href="/explore">탐색</a>
                <a href="/fishing">낚시</a>
                <a href="/shop">상점</a>
                <a href="/inventory" aria-current="page">인벤토리</a>
            </nav>
            <a href="/mypage">마이페이지</a>
        </header>
        <main class="notice-shell">
            <header class="notice-heading">
                <p>인벤토리</p>
                <h1>인벤토리</h1>
                <span>보유 <?= $escape($currencyName) ?> <?= (int) $balance ?></span>
            </header>
            <form method="get" class="board-search-form">
                <select name="category" aria-label="&#52852;&#53580;&#44256;&#47532;">
                    <option value="0">&#51204;&#52404; &#52852;&#53580;&#44256;&#47532;</option>
                    <?php foreach($categories as $category): ?>
                    <option value="<?= (int) $category['id'] ?>" <?= $categoryFilter === (int) $category['id'] ? ' selected' : '' ?>><?= $escape($category['name']) ?></option>
                    <?php endforeach; ?>
                </select>
                <button>&#48372;&#44592;</button>
            </form>
            <div class="public-gallery-list">
                <?php foreach($items as $item): ?>
                <article>
                    <?php if(($item['imagePath']??'')!==''): ?>
                    <img src="<?= $escape($item['imagePath']) ?>" alt="" />
                    <?php else: ?>
                    <span class="gallery-placeholder">아이템</span>
                    <?php endif; ?>
                    <strong><?= $escape($item['name']) ?> × <?= (int) $item['quantity'] ?></strong>
                    <small><?= $escape($item['categoryName'] ?? $item['type']) ?> · <?= $escape($item['description']) ?></small>
                </article>
                <?php endforeach; ?>
                <?php if($items===[]): ?>
                <p class="notice-empty">보유한 아이템이 없습니다.</p>
                <?php endif; ?>
            </div>
        </main>
    </body>
</html>
