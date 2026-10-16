<?php
declare(strict_types=1);
$user = namyu_current_user();
if ($user === null) namyu_redirect('/login?next=/adventure');
$admin = ($path ?? '') === '/admin/adventure';
if ($admin && !namyu_is_admin()) namyu_redirect('/admin');
$escape = static fn(mixed $value): string => namyu_escape($value);
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (!namyu_verify_csrf()) throw new RuntimeException('요청이 만료되었습니다.');
        if ($admin) {
            if (($_POST['action'] ?? '') === 'delete') {
                $config = namyu_adventure_config();
                $kind = (string) ($_POST['kind'] ?? '');
                if (!in_array($kind, ['recipes', 'monsters', 'clues', 'skills', 'outcomes'], true)) throw new RuntimeException('유형을 확인해 주세요.');
                unset($config[$kind][(string) ($_POST['id'] ?? '')]);
                namyu_db()->prepare('UPDATE settings SET value_json=? WHERE `key`=?')->execute([json_encode($config, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'adventure']);
            } else {
                if(($_POST['kind']??'')==='map' && ($_FILES['map_image']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){$image=namyu_store_uploaded_image($_FILES['map_image']);if($image===null)throw new RuntimeException('지도 이미지 파일을 확인해 주세요.');$_POST['mapImage']=$image;}
                if(($_POST['kind']??'')==='monsters' && ($_FILES['monster_image']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE){$thumbnail=null;$image=namyu_store_uploaded_image($_FILES['monster_image'],104857600,$thumbnail,1024);if($image===null)throw new RuntimeException('몬스터 이미지는 PNG·JPEG·WebP·GIF 파일로 올려 주세요.');$_POST['image']=$image;}
                namyu_save_adventure_config($_POST);
            }
        } else namyu_adventure_action((int) $user['id'], (string) ($_POST['action'] ?? ''), (string) ($_POST['id'] ?? ''), (int) ($_POST['revision'] ?? -1));
        $returnTab=(string)($_POST['kind']??'overview');
        namyu_redirect($admin ? '/admin/adventure?tab='.urlencode(in_array($returnTab,['clues','recipes','monsters','skills','outcomes','stats','map'],true)?$returnTab:'overview').'&saved=1' : '/adventure'.((int)($_POST['region_id']??0)>0?'?region_id='.(int)$_POST['region_id']:''));
    } catch (Throwable $exception) { $error = $exception instanceof RuntimeException && !$exception instanceof PDOException ? $exception->getMessage() : '처리하지 못했습니다. 다시 시도해 주세요.'; }
}
$config = namyu_adventure_config();
$state = namyu_adventure_state((int) $user['id']);
$selectedCharacter=namyu_inventory_character((int)$user['id']);
$battleCharacter=(int)($state['battle']['character']??0);
$usableItems=$battleCharacter>0 ? (static function(int $character): array {$stmt=namyu_db()->prepare('SELECT i.id,i.name,i.hp_effect,i.mp_effect,ci.quantity FROM character_inventory ci JOIN economy_items i ON i.id=ci.item_id WHERE ci.character_id=? AND ci.quantity>0 AND i.status="published" AND i.can_use=1 ORDER BY i.name');$stmt->execute([$character]);return $stmt->fetchAll();})($battleCharacter) : [];
$craftHistory=namyu_db()->prepare('SELECT l.created_at,l.details_json,c.name FROM economy_logs l LEFT JOIN characters c ON c.id=l.character_id WHERE l.user_id=? AND l.action="craft" ORDER BY l.id DESC LIMIT 30');$craftHistory->execute([$user['id']]);
$items = namyu_items();
$itemNames = array_column($items, 'name', 'id');
$regionId=max(0,(int)($_GET['region_id']??$_POST['region_id']??0));
$publicRegions=array_column(namyu_explore_regions(),null,'id');
if(!$admin&&$regionId>0&&!isset($publicRegions[$regionId])){http_response_code(404);require __DIR__.'/../partials/not-found.php';return;}
$regionHasOutcomes=(bool)array_filter($config['outcomes']??[],static fn(array $entry):bool=>(int)$entry['region']===$regionId);
$availableMonsters=array_filter($config['monsters']??[],static fn(array $monster):bool=>$regionId>0?false:empty($monster['regions']));
$availableClues=array_filter($config['clues']??[],static fn(array $clue):bool=>isset($publicRegions[$clue['region']])&&(!$regionId||(int)$clue['region']===$regionId));
$formFields = static function (string $action, string $id = '') use ($state, $escape): void { ?>
    <input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>">
    <input type="hidden" name="revision" value="<?= (int) ($state['revision'] ?? 0) ?>">
    <input type="hidden" name="character_id" value="<?= (int)namyu_inventory_character((int)namyu_current_user()['id']) ?>">
    <input type="hidden" name="action" value="<?= $escape($action) ?>">
    <input type="hidden" name="id" value="<?= $escape($id) ?>">
    <input type="hidden" name="region_id" value="<?= (int)($_GET['region_id']??$_POST['region_id']??0) ?>">
<?php };
if ($admin) { require __DIR__ . '/../admin/admin-adventure.php'; return; }
?>
<!doctype html>
<html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>조사 · 조합 · 전투</title>
<link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3"><link rel="stylesheet" href="/assets/css/feature/adventure.css?v=20261015-3"></head>
<body><main class="adventure-shell">
<nav><a href="/home">홈</a><a href="/explore">탐색</a><a href="/inventory">인벤토리</a><?php if (namyu_is_admin()): ?><a href="<?= $admin ? '/adventure' : '/admin/adventure' ?>"><?= $admin ? '플레이 화면' : '조사·조합·전투 관리' ?></a><?php endif; ?></nav>
<h1><?= $admin ? '조사 · 조합 · 전투 관리' : '조사 · 조합 · 전투' ?></h1>
<?php if($regionId>0): ?><p><a href="/explore">← 맵으로</a> · 현재 지역 <strong><?= $escape($publicRegions[$regionId]['name']) ?></strong></p><?php else: ?><p><a href="/explore">맵에서 지역을 선택하면 해당 지역의 조사와 몬스터를 볼 수 있습니다.</a></p><?php endif; ?>
<?php if ($error !== ''): ?><p role="alert"><?= $escape($error) ?></p><?php endif; ?>
<?php namyu_render_inventory_selector((int)$user['id']); ?>
<?php $exploreResult=$state['exploreResult']??null;if($exploreResult&&(int)$exploreResult['region']===$regionId&&($state['battle']['status']??'')==='active'): ?><section class="adventure-message"><h2><?= $escape($exploreResult['name']) ?></h2><p><?= nl2br($escape($exploreResult['text'])) ?></p></section><?php endif; ?>
<?php if (isset($state['message'])): ?><p class="adventure-message" role="status"><?= $escape($state['message']) ?></p><?php endif; ?>
<div class="adventure-grid"><section><h2>조사</h2>
<?php $publicRegions = array_column(namyu_explore_regions(), 'name', 'id'); foreach ($availableClues as $id => $clue): ?>
<article><h3><?= $escape($clue['name']) ?></h3><small><?= $escape($publicRegions[$clue['region']]) ?></small>
<?php if (!empty($state['discovered'][$id])): ?><p class="adventure-clue"><?= $escape($clue['text']) ?></p><?php endif; ?>
<form method="post"><?php $formFields('investigate', $id); ?><button>조사하기</button></form></article>
<?php endforeach; ?><?php if (empty($availableClues)): ?><p>등록된 조사 지점이 없습니다.</p><?php endif; ?></section>
<section><h2>조합</h2><p>조합 시 재료를 소모합니다.</p>
<?php foreach ($config['recipes'] ?? [] as $id => $recipe): ?><article><h3><?= $escape($recipe['name']) ?></h3><p><?= $escape($itemNames[$recipe['material']] ?? '사용 불가') ?> × <?= (int) $recipe['quantity'] ?> → <?= $escape($itemNames[$recipe['result']] ?? '사용 불가') ?> × <?= (int) $recipe['output'] ?></p><p>성공률 <?= (int)($recipe['successRate']??100) ?>% · 실패 시 재료 <?= ($recipe['consumeOnFailure']??true)?'소모':'보존' ?></p><form method="post"><?php $formFields('craft', $id); ?><button>조합하기</button></form></article><?php endforeach; ?>
<?php if (empty($config['recipes'])): ?><p>등록된 조합법이 없습니다.</p><?php endif; ?></section>
<section><h2>전투</h2>
<?php $battle = $state['battle'] ?? []; $battleStatus = $battle['status'] ?? ''; ?>
<?php if ($battle && in_array($battleStatus, ['active','won','lost','fled'], true)):
    $myHpMax = max(1, (int)($battle['stats']['hp'] ?? 100));
    $myHp = max(0, (int) $battle['hp']);
    $myMpMax = max(0, (int)($battle['stats']['mp'] ?? 0));
    $myMp = max(0, (int)($battle['mp'] ?? 0));
    $enemyHpMax = max(1, (int) $battle['monster']['hp']);
    $enemyHp = max(0, (int) $battle['enemyHp']);
    $statusLabel = ['active'=>'전투 중','won'=>'승리','lost'=>'패배','fled'=>'도주'][$battleStatus] ?? '';
?>
<div class="battle-stage is-<?= $escape($battleStatus) ?>">
    <div class="battle-topbar">
        <span class="battle-turn"><?= (int) $battle['turn'] ?>턴</span>
        <span class="battle-status-badge is-<?= $escape($battleStatus) ?>"><?= $escape($statusLabel) ?></span>
    </div>
    <div class="battle-enemy">
        <div class="battle-portrait">
            <?php if(!empty($battle['monster']['image'])): ?><img src="<?= $escape($battle['monster']['image']) ?>" alt="<?= $escape($battle['monster']['name']) ?>"><?php else: ?><span class="battle-portrait-fallback">👾</span><?php endif; ?>
        </div>
        <div class="battle-hpblock">
            <div class="battle-hplabel"><b><?= $escape($battle['monster']['name']) ?></b><span><?= $enemyHp ?> / <?= $enemyHpMax ?></span></div>
            <meter class="battle-hpbar is-enemy" min="0" max="<?= $enemyHpMax ?>" value="<?= $enemyHp ?>" low="<?= (int) round($enemyHpMax * 0.3) ?>"></meter>
        </div>
    </div>
    <div class="battle-player">
        <div class="battle-hpblock">
            <div class="battle-hplabel"><b>내 캐릭터</b><span>HP <?= $myHp ?> / <?= $myHpMax ?></span></div>
            <meter class="battle-hpbar is-hp" min="0" max="<?= $myHpMax ?>" value="<?= $myHp ?>" low="<?= (int) round($myHpMax * 0.3) ?>"></meter>
            <?php if($myMpMax > 0): ?>
            <div class="battle-hplabel"><b>MP</b><span><?= $myMp ?> / <?= $myMpMax ?></span></div>
            <meter class="battle-hpbar is-mp" min="0" max="<?= $myMpMax ?>" value="<?= $myMp ?>"></meter>
            <?php endif; ?>
            <p class="battle-mystats">공격 <?= (int)($battle['stats']['attack']??12) ?> · 방어 <?= (int)($battle['stats']['defense']??0) ?></p>
        </div>
    </div>
    <?php if (isset($state['message'])): ?><p class="battle-log" role="status"><?= $escape($state['message']) ?></p><?php endif; ?>
    <?php if ($battleStatus === 'active'): ?>
    <div class="battle-commands">
        <div class="battle-command-row">
            <?php foreach (['attack'=>['공격','⚔️'],'defend'=>['방어','🛡️'],'flee'=>['도주','🏃']] as $action=>$meta): ?>
            <form method="post"><?php $formFields($action); ?><button class="battle-cmd is-<?= $escape($action) ?>"><span class="battle-cmd-icon"><?= $meta[1] ?></span><?= $escape($meta[0]) ?></button></form>
            <?php endforeach; ?>
        </div>
        <?php if(!empty($battle['skills'])): ?>
        <div class="battle-command-group"><h3>스킬</h3><div class="battle-command-row">
        <?php foreach($battle['skills'] as $skillId=>$skill): ?>
        <form method="post"><?php $formFields('skill',$skillId); ?><button class="battle-cmd is-skill" <?= ($battle['mp']??0)<$skill['manaCost']?'disabled':'' ?>><span><?= $escape($skill['name']) ?></span><small>마력 <?= (int)$skill['manaCost'] ?> · <?= $skill['effect']==='heal'?'회복':'피해' ?></small></button></form>
        <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
        <?php if(!empty($usableItems)): ?>
        <div class="battle-command-group"><h3>아이템</h3><div class="battle-command-row">
        <?php foreach($usableItems as $usable): ?>
        <form method="post"><?php $formFields('item',(string)$usable['id']); ?><button class="battle-cmd is-item"><span><?= $escape($usable['name']) ?> ×<?= (int)$usable['quantity'] ?></span><small>체력 <?= sprintf('%+d',(int)$usable['hp_effect']) ?> · 마력 <?= sprintf('%+d',(int)$usable['mp_effect']) ?></small></button></form>
        <?php endforeach; ?>
        </div></div>
        <?php endif; ?>
        <p class="battle-hint">방어하면 받는 피해가 줄어듭니다. 회복 스킬·아이템도 한 턴을 소모합니다. 도주는 즉시 성공하지만 보상이 없습니다.</p>
    </div>
    <?php else: ?>
    <div class="battle-result-actions"><a href="/adventure<?= $regionId>0?'?region_id='.$regionId:'' ?>" class="battle-cmd is-attack">계속</a></div>
    <?php endif; ?>
</div>
<?php else: foreach ($availableMonsters as $id => $monster): ?><article class="battle-monster-card"><?php if(!empty($monster['image'])): ?><img class="adventure-monster-image" src="<?= $escape($monster['image']) ?>" alt="<?= $escape($monster['name']) ?>"><?php endif; ?><h3><?= $escape($monster['name']) ?></h3><p>체력 <?= (int) $monster['hp'] ?> · 공격력 <?= (int) $monster['attack'] ?> · 승리 보상 <?= (int) $monster['reward'] ?></p><?php if(!empty($monster['rewardItem'])): ?><p>아이템 보상 <?= $escape($itemNames[$monster['rewardItem']]??'사용 불가') ?> × <?= (int)$monster['rewardQuantity'] ?> · 획득 확률 <?= (int)$monster['dropRate'] ?>%</p><?php endif; ?><form method="post"><?php $formFields('start', $id); ?><button class="battle-start-btn">⚔️ 전투 시작</button></form></article><?php endforeach; endif; ?>
<?php if (empty($availableMonsters) && !in_array($battleStatus, ['active','won','lost','fled'], true)): ?><p>등록된 몬스터가 없습니다.</p><?php endif; ?></section></div>
<section><h2>최근 조합 결과</h2><?php foreach($craftHistory->fetchAll() as $entry): $details=json_decode($entry['details_json'],true)?:[]; ?><p><?= $escape($entry['created_at']) ?> · <?= $escape($entry['name']??'삭제된 캐릭터') ?> · <?= $escape($details['name']??'조합') ?> · <?= !empty($details['success'])?'성공':'실패' ?> · 재료 소모 <?= (int)($details['consumed']??0) ?>개</p><?php endforeach; ?></section>
</main><script src="/assets/js/admin/adventure-editor.js?v=20261015-4" defer></script></body></html>
