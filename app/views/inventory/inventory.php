<?php
declare(strict_types=1);
$escape = static fn(mixed $value): string => namyu_escape($value);
$user = namyu_current_user();
if ($user === null) {
    namyu_redirect('/login?next=/inventory');
}
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!namyu_verify_csrf()) throw new RuntimeException('요청이 만료되었습니다.');
        if(($_POST['action']??'')==='use')namyu_use_inventory_item((int)$user['id'],(int)($_POST['item_id']??0),(int)($_POST['quantity']??1),(string)($_POST['request_key']??''));
        else namyu_inventory_transfer((int)$user['id'], (string)($_POST['action']??''), (int)($_POST['item_id']??0), (int)($_POST['quantity']??1), (int)($_POST['target']??0), (string)($_POST['request_key']??''));
        namyu_redirect('/inventory?completed=1');
    } catch(Throwable $exception) { $error=$exception instanceof RuntimeException && !$exception instanceof PDOException ? $exception->getMessage() : '처리하지 못했습니다. 다시 확인해 주세요.'; }
}
$characterId = namyu_inventory_character((int)$user['id']);
$legacyStatement=namyu_db()->prepare('SELECT COALESCE(SUM(quantity),0) FROM user_inventory WHERE user_id=?');$legacyStatement->execute([$user['id']]);$legacyQuantity=(int)$legacyStatement->fetchColumn();
$giftQuery=mb_substr(trim((string)($_GET['character_name']??'')),0,80);
$recipients=namyu_character_search($giftQuery);
$history=namyu_db()->prepare('SELECT l.*,c.name AS characterName,t.name AS targetName FROM economy_logs l LEFT JOIN characters c ON c.id=l.character_id LEFT JOIN characters t ON t.id=l.target_character_id WHERE l.user_id=? OR t.owner_id=? ORDER BY l.id DESC LIMIT 50');$history->execute([$user['id'],$user['id']]);
$transactionFields=static function(string $action, int $item=0) use($escape,$characterId): void { ?>
<input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>"><input type="hidden" name="character_id" value="<?= (int)$characterId ?>"><input type="hidden" name="action" value="<?= $escape($action) ?>"><input type="hidden" name="item_id" value="<?= $item ?>"><input type="hidden" name="request_key" value="<?= bin2hex(random_bytes(16)) ?>">
<?php };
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
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
        <link rel="stylesheet" href="/assets/css/feature/inventory.css?v=20261015-1" />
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
                <a href="/skills">스킬</a>
            </nav>
            <a href="/mypage">마이페이지</a>
        </header>
        <main class="notice-shell">
            <header class="notice-heading">
                <p>인벤토리</p>
                <h1>인벤토리</h1>
                <span>보유 <?= $escape($currencyName) ?> <?= (int) $balance ?></span>
            </header>
            <?php namyu_render_inventory_selector((int)$user['id']); ?>
            <?php if($characterId!==null): $resources=namyu_character_resources($characterId); ?><p>체력 <?= $resources['hp'] ?> / <?= $resources['maxHp'] ?> · 마력 <?= $resources['mp'] ?> / <?= $resources['maxMp'] ?></p><?php endif; ?>
            <?php if($error!==''): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
            <?php if(isset($_GET['completed'])): ?><p role="status">처리했습니다.</p><?php endif; ?>
            <?php if($legacyQuantity>0): ?><section class="inventory-panel"><h2>이전 보유품 <?= $legacyQuantity ?>개</h2><p>선택한 캐릭터에게 이전합니다. 이미 방에 배치한 가구는 해당 방의 캐릭터에게 배정됩니다. 이전 전 물품은 선물·판매·조합에 사용하지 않습니다.</p><form method="post"><?php $transactionFields('migrate'); ?><button <?= $characterId===null?'disabled':'' ?>>선택한 캐릭터로 기존 보유품 이전</button></form></section><?php endif; ?>
            <form method="get" class="board-search-form"><label>선물 받을 캐릭터명<input name="character_name" maxlength="80" value="<?= $escape($giftQuery) ?>" placeholder="캐릭터명으로 검색"></label><button>캐릭터 찾기</button></form>
            <?php if($giftQuery!=='' && !$recipients): ?><p>일치하는 공개 캐릭터가 없습니다.</p><?php endif; ?>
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
                    <?php if($characterId!==null): ?>
                    <?php if(!empty($item['can_use'])): ?><form method="post" class="inventory-action"><?php $transactionFields('use',(int)$item['id']); ?><span>체력 <?= sprintf('%+d',(int)$item['hp_effect']) ?> · 마력 <?= sprintf('%+d',(int)$item['mp_effect']) ?><?php if(!empty($item['stat_key']) && !empty($item['stat_effect'])): ?> / <?= $escape($item['stat_key']) ?> +<?= (int)$item['stat_effect'] ?><?php endif; ?></span><label>수량<input name="quantity" type="number" min="1" max="<?= min(99,(int)$item['quantity']) ?>" value="1" required></label><button>사용</button></form><?php endif; ?>
                    <?php if(!empty($item['can_sell'])): ?><form method="post" class="inventory-action"><?php $transactionFields('sell',(int)$item['id']); ?><span>개당 판매가 <?= (int)$item['sell_price'] ?> <?= $escape($currencyName) ?></span><label>수량<input type="number" name="quantity" min="1" max="<?= min(999,(int)$item['quantity']) ?>" value="1" required></label><button>판매</button></form><?php endif; ?>
                    <?php if(!empty($item['can_gift']) && $recipients): ?><form method="post" class="inventory-action"><?php $transactionFields('gift',(int)$item['id']); ?><label>받을 캐릭터<select name="target" required><?php foreach($recipients as $recipient): if((int)$recipient['id']===$characterId)continue; ?><option value="<?= (int)$recipient['id'] ?>"><?= $escape($recipient['name']) ?> · #<?= (int)$recipient['id'] ?></option><?php endforeach; ?></select></label><label>수량<input name="quantity" type="number" min="1" max="<?= min(999,(int)$item['quantity']) ?>" value="1" required></label><button>선물 보내기</button></form><?php endif; ?>
                    <?php endif; ?>
                </article>
                <?php endforeach; ?>
                <?php if($items===[]): ?>
                <p class="notice-empty">보유한 아이템이 없습니다.</p>
                <?php endif; ?>
            </div>
            <section class="inventory-panel"><h2>최근 거래 · 획득 기록</h2><?php foreach($history->fetchAll() as $entry): $details=json_decode($entry['details_json'],true)?:[]; ?><p><?= $escape($entry['created_at']) ?> · <?= $escape($entry['characterName']??'이전 보유품') ?><?= $entry['targetName'] ? ' → '.$escape($entry['targetName']) : '' ?> · <?= $escape(['gift'=>'선물','sell'=>'판매','buy'=>'구매','migrate'=>'이전','craft'=>'조합','battle'=>'전투 보상','explore'=>'탐색 보상','fishing'=>'낚시 보상'][$entry['action']]??$entry['action']) ?> · <?= $escape($details['name']??'') ?> <?= (int)$entry['quantity'] ?>개 · 재화 <?= (int)$entry['amount'] ?><?= isset($details['success']) ? ($details['success']?' · 성공':' · 실패') : '' ?></p><?php endforeach; ?></section>
        </main>
    </body>
</html>
