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
        $currentState=namyu_adventure_state((int)$user['id']);
        if(($currentState['battle']['status']??'')==='active')namyu_redirect('/adventure?region_id='.(int)$_POST['region_id']);
        namyu_redirect('/explore?completed=1&region_id='.(int)$_POST['region_id']);
    } else {
        $error = '지역 상태를 확인하거나 3초 뒤 다시 시도해 주세요.';
    }
}
$regions = namyu_explore_regions(false);
$config = namyu_adventure_config();
?>
<!doctype html>
<html lang="ko">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width,initial-scale=1" />
        <title>탐색 · <?= $escape($site['name'] ?? 'NAMYU') ?></title>
        <link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3" />
        <link rel="stylesheet" href="/assets/css/core/published-page.css?v=20261015-8" />
        <link rel="stylesheet" href="/assets/css/feature/adventure-map.css?v=20261015-3" />
    </head>
    <body>
        <header class="published-header">
            <a href="/home">
                <b>N</b>
                <?= $escape($site['name'] ?? 'NAMYU') ?>
            </a>
            <nav>
                <a href="/adventure">조사 · 조합 · 전투</a>
                <a href="/explore" aria-current="page">탐색</a>
                <a href="/inventory">인벤토리</a>
                <a href="/shop">상점</a>
            </nav>
            <a href="/mypage">마이페이지</a>
        </header>
        <main class="notice-shell">
            <?php if ($user !== null) namyu_render_inventory_selector((int)$user['id']); ?>
            <header class="notice-heading">
                <p>탐색</p>
                <h1>탐색</h1>
                <span>지역을 선택해 보상을 획득합니다.</span>
            </header>
            <?php if($success!==''): ?>
            <p class="board-form-success" role="status"><?= $escape($success) ?></p>
            <?php $result=$user!==null?(namyu_adventure_state((int)$user['id'])['exploreResult']??null):null;if($result&&(int)$result['region']===(int)($_GET['region_id']??0)): ?><section class="explore-result" role="status"><h2><?= $escape($result['name']) ?></h2><p><?= nl2br($escape($result['text'])) ?></p><?php if($result['rewardItem']>0): ?><p>아이템 <?= $escape(namyu_item((int)$result['rewardItem'])['name']??'획득 아이템') ?> × <?= (int)$result['rewardQuantity'] ?></p><?php endif; ?><p>획득 재화 <?= (int)$result['reward'] ?></p></section><?php endif; ?>
            <?php endif; ?>
            <?php if($error!==''): ?>
            <p class="board-form-error"><?= $escape($error) ?></p>
            <?php endif; ?>
            <?php $mapRegions=$regions;require __DIR__.'/adventure-map.php'; ?>
            <div class="public-gallery-list">
                <?php $mapRegions=$regions; ?>
                <?php foreach($regions as $region): ?>
                <article id="explore-region-<?= (int)$region['id'] ?>">
                    <?php if(($region['imagePath']??'')!==''): ?>
                    <img src="<?= $escape($region['imagePath']) ?>" alt="" />
                    <?php else: ?>
                    <span class="gallery-placeholder">탐색 지역</span>
                    <?php endif; ?>
                    <strong><?= $escape($region['name']) ?></strong>
                    <small>조사 <?= count(array_filter($config['clues']??[],static fn($entry)=>(int)$entry['region']===(int)$region['id'])) ?>곳 · 몬스터 <?= count(array_filter($config['monsters']??[],static fn($entry)=>in_array((int)$region['id'],$entry['regions']??[],true))) ?>종</small>
                    <small><?= $escape($region['description']) ?></small>
                    <small>등록된 탐색 결과 <?= count(array_filter($config['outcomes']??[],static fn($entry)=>(int)$entry['region']===(int)$region['id'])) ?>개 중 하나가 선택됩니다.</small>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>" />
                        <input type="hidden" name="region_id" value="<?= (int) $region['id'] ?>" />
                        <?php $hasOutcomes=(bool)array_filter($config['outcomes']??[],static fn($entry)=>(int)$entry['region']===(int)$region['id']); ?><button type="submit" <?= !$hasOutcomes?'disabled':'' ?>><?= $hasOutcomes?'탐색하기':'등록된 탐색 결과 없음' ?></button>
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
