<?php
declare(strict_types=1);
$tabs=['overview'=>'운영 현황','map'=>'맵·지역 연결','outcomes'=>'탐색 결과','clues'=>'조사 지점','monsters'=>'몬스터','recipes'=>'조합법','skills'=>'스킬','stats'=>'전투 규칙'];
$tab=(string)($_GET['tab']??$_GET['edit_kind']??$_POST['kind']??'overview');
if(!isset($tabs[$tab]))$tab='overview';
$regions=namyu_explore_regions(true);
$regionNames=array_column($regions,'name','id');
$entryKinds=['clues','monsters','recipes','skills','outcomes'];
$editingId=(string)($_GET['edit']??$_POST['id']??'');
$editingEntry=$config[$tab][$editingId]??[];
$showForm=in_array($tab,$entryKinds,true)&&(isset($_GET['new'])||$editingId!==''||($error!==''&&($_POST['action']??'')!=='delete'));
if($error!==''&&$showForm)$editingEntry=array_replace($editingEntry,$_POST);
$query=mb_substr(trim((string)($_GET['q']??'')),0,80);
$regionFilter=max(0,(int)($_GET['region']??0));
$entries=array_filter($config[$tab]??[],static function($entry)use($query,$regionFilter,$tab):bool{
    if(!is_array($entry)||!isset($entry['name']))return false;
    if($query!==''&&mb_stripos($entry['name'],$query)===false)return false;
    return !$regionFilter||(in_array($tab,['clues','outcomes'],true)?(int)($entry['region']??0)===$regionFilter:in_array($regionFilter,$entry['regions']??[],true));
});
$summary=static function(array $entry,string $kind)use($itemNames):string{
    return match($kind){
        'monsters'=>'체력 '.$entry['hp'].' · 공격 '.$entry['attack'].' · 방어 '.($entry['defense']??0),
        'recipes'=>($itemNames[$entry['material']]??'삭제된 재료').' × '.$entry['quantity'].' → '.($itemNames[$entry['result']]??'삭제된 결과').' × '.$entry['output'],
        'skills'=>($entry['effect']==='heal'?'회복':'피해').' · '.$entry['formula'].' · 마력 '.$entry['manaCost'],
        'outcomes'=>mb_substr($entry['text']??'',0,70).' · 가중치 '.($entry['weight']??1),
        default=>mb_substr($entry['text']??'',0,70),
    };
};
?>
<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>조사 · 조합 · 전투 관리</title>
<link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3"><link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261014-21"><link rel="stylesheet" href="/assets/css/admin/admin-adventure.css?v=20261015-4"><link rel="stylesheet" href="/assets/css/feature/adventure-map.css?v=20261015-3"></head>
<body class="admin-page"><div class="admin-layout"><aside><a class="admin-brand" href="/admin">NAMYU KIT</a><nav></nav></aside><main class="adventure-admin">
<header class="adventure-admin-heading"><div><p>활동·경제</p><h1>조사 · 조합 · 전투 관리</h1><span>지역 연결과 콘텐츠·보상 설정을 관리합니다.</span></div><a class="adventure-link-button" href="/explore">플레이 맵 보기 ↗</a></header>
<nav class="adventure-admin-tabs" aria-label="관리 분류"><?php foreach($tabs as $key=>$label): ?><a href="/admin/adventure?tab=<?= $key ?>" <?= $key===$tab?'aria-current="page"':'' ?>><?= $escape($label) ?><?php if(in_array($key,$entryKinds,true)): ?><span><?= count($config[$key]??[]) ?></span><?php endif; ?></a><?php endforeach; ?></nav>
<?php if($error!==''): ?><p class="admin-alert error" role="alert"><?= $escape($error) ?></p><?php endif; ?>
<?php if(isset($_GET['saved'])): ?><p class="admin-alert success" role="status">저장했습니다.</p><?php endif; ?>
<?php if($tab==='overview'): ?>
<?php $fallen=namyu_db()->query('SELECT c.id,c.name,r.mp FROM character_resources r JOIN characters c ON c.id=r.character_id WHERE r.hp=0 ORDER BY c.name LIMIT 50')->fetchAll(); if($fallen): ?><section class="adventure-notice"><h2>체력 0 · 전투 이탈 캐릭터</h2><?php foreach($fallen as $character): ?><p><?= $escape($character['name']) ?> · HP 0 · MP <?= (int)$character['mp'] ?> · <a href="/admin/characters?edit=<?= (int)$character['id'] ?>">캐릭터 확인</a></p><?php endforeach; ?></section><?php endif; ?>
<div class="adventure-stat-cards"><?php foreach(['map'=>['탐색 지역',count($regions)],'clues'=>['조사 지점',count($config['clues']??[])],'monsters'=>['몬스터',count($config['monsters']??[])],'recipes'=>['조합법',count($config['recipes']??[])],'skills'=>['스킬',count($config['skills']??[])]] as $key=>$card): ?><a href="/admin/adventure?tab=<?= $key ?>"><span><?= $escape($card[0]) ?></span><strong><?= $card[1] ?></strong><small>목록 보기 →</small></a><?php endforeach; ?></div>
<section class="adventure-admin-panel"><div class="adventure-section-heading"><h2>지역별 연결 현황</h2><a href="/admin/adventure?tab=map">맵 설정</a></div>
<div class="adventure-table-wrap"><table><thead><tr><th>지역</th><th>공개 상태</th><th>탐색 결과</th><th>출현 몬스터</th><th>관리</th></tr></thead><tbody>
<?php foreach($regions as $region): $regionClues=array_filter($config['outcomes']??[],static fn($entry)=>(int)$entry['region']===(int)$region['id']);$regionMonsters=array_filter($config['monsters']??[],static fn($entry)=>in_array((int)$region['id'],$entry['regions']??[],true)); ?>
<tr><td><strong><?= $escape($region['name']) ?></strong></td><td><span class="adventure-badge"><?= $region['status']==='published'?'공개':'비공개' ?></span></td><td><?= count($regionClues) ?>개</td><td><?= count($regionMonsters) ?>종<?php if(!$regionMonsters): ?><small class="adventure-muted">연결 없음</small><?php endif; ?></td><td><a href="/admin/adventure?tab=outcomes&amp;region=<?= (int)$region['id'] ?>">탐색 결과 관리</a></td></tr>
<?php endforeach; ?></tbody></table></div><?php if(!$regions): ?><div class="adventure-empty">등록된 지역이 없습니다. <a href="/admin/explore?new=1">지역 등록</a></div><?php endif; ?></section>
<?php $unlinked=count(array_filter($config['monsters']??[],static fn($entry)=>empty($entry['regions'])));if($unlinked): ?><p class="adventure-notice">지역 미연결 몬스터 <?= $unlinked ?>종은 기존 자유 전투에서 이용할 수 있습니다. <a href="/admin/adventure?tab=monsters">출현 지역 연결하기</a></p><?php endif; ?>
<?php elseif($tab==='stats'): ?><section class="adventure-admin-panel adventure-edit-panel"><?php require __DIR__.'/adventure-settings-form.php'; ?></section>
<?php elseif($tab==='map'): ?>
<section class="adventure-admin-panel"><div class="adventure-section-heading"><div><h2>맵·지역 배치</h2><p>지역을 드래그하여 옮긴 뒤 맵 배치를 저장하세요. 공개 맵에서는 지역을 선택하여 탐색합니다.</p></div><a href="/admin/explore?new=1">지역 추가</a></div>
<?php $mapRegions=$regions;require __DIR__.'/../explore/adventure-map.php'; ?>
<form method="post" enctype="multipart/form-data" class="adventure-edit-form"><?php $formFields('save'); ?><input type="hidden" name="kind" value="map"><input type="hidden" name="mapImage" value="<?= $escape($config['map']['image']??'') ?>"><label>지도 배경 이미지<input type="file" name="map_image" accept="image/png,image/jpeg,image/webp,image/gif"></label>
<div class="adventure-table-wrap"><table><thead><tr><th>지역</th><th>가로 위치 (%)</th><th>세로 위치 (%)</th><th>지역 정보</th></tr></thead><tbody><?php foreach($regions as $index=>$region): $point=$config['map']['points'][$region['id']]??['x'=>20+($index%3)*30,'y'=>25+intdiv($index,3)*25]; ?><tr><td><?= $escape($region['name']) ?></td><?php foreach(['x','y'] as $axis): ?><td><input aria-label="<?= $escape($region['name'].' '.$axis) ?>" type="number" name="points[<?= (int)$region['id'] ?>][<?= $axis ?>]" min="5" max="95" step="0.1" value="<?= max(5,min(95,(float)$point[$axis])) ?>" required></td><?php endforeach; ?><td><a href="/admin/explore?edit=<?= (int)$region['id'] ?>">지역 편집</a></td></tr><?php endforeach; ?></tbody></table></div><button>맵 배치 저장</button></form></section>
<?php elseif($showForm): $kind=$tab;$label=$tabs[$tab]; ?>
<section class="adventure-admin-panel adventure-edit-panel"><div class="adventure-section-heading"><h2><?= $escape($label) ?> <?= $editingId!==''?'편집':'등록' ?></h2><a href="/admin/adventure?tab=<?= $tab ?>">목록으로</a></div><?php require __DIR__.'/adventure-entry-form.php'; ?></section>
<?php else: ?>
<section class="adventure-admin-panel"><div class="adventure-section-heading"><div><h2><?= $escape($tabs[$tab]) ?> 목록</h2><p>총 <?= count($config[$tab]??[]) ?>개 · 검색 결과 <?= count($entries) ?>개</p></div><a class="adventure-link-button" href="/admin/adventure?tab=<?= $tab ?>&amp;new=1&amp;region=<?= $regionFilter ?>">+ <?= $escape($tabs[$tab]) ?> 등록</a></div>
<form method="get" class="adventure-filter"><input type="hidden" name="tab" value="<?= $escape($tab) ?>"><input name="q" aria-label="이름 검색" placeholder="이름으로 검색" maxlength="80" value="<?= $escape($query) ?>"><?php if(in_array($tab,['clues','monsters','outcomes'],true)): ?><select name="region" aria-label="지역 필터"><option value="0">전체 지역</option><?php foreach($regionNames as $id=>$name): ?><option value="<?= (int)$id ?>" <?= (int)$id===$regionFilter?'selected':'' ?>><?= $escape($name) ?></option><?php endforeach; ?></select><?php endif; ?><button>검색</button></form>
<div class="adventure-table-wrap"><table><thead><tr><th>이름</th><th>설정 요약</th><th><?= in_array($tab,['clues','monsters','outcomes'],true)?'연결 지역':'운영 설정' ?></th><th>관리</th></tr></thead><tbody><?php foreach($entries as $id=>$entry): ?>
<tr><td><?php if($tab==='monsters'&&!empty($entry['image'])): ?><img class="adventure-monster-thumb" src="<?= $escape($entry['image']) ?>" alt=""><?php endif; ?><a href="/admin/adventure?tab=<?= $tab ?>&amp;edit=<?= $escape($id) ?>"><strong><?= $escape($entry['name']) ?></strong></a></td><td><?= $escape($summary($entry,$tab)) ?><?php if($tab==='monsters'): ?><small>보상 <?= (int)$entry['reward'] ?> · <?= $escape($itemNames[$entry['rewardItem']??0]??'아이템 없음') ?><?php if(!empty($entry['rewardItem'])): ?> × <?= (int)$entry['rewardQuantity'] ?> (<?= (int)$entry['dropRate'] ?>%)<?php endif; ?></small><?php endif; ?></td><td>
<?php if($tab==='monsters'): foreach($entry['regions']??[] as $region): ?><span class="adventure-badge"><?= $escape($regionNames[$region]??'삭제된 지역') ?></span><?php endforeach; if(empty($entry['regions'])): ?><span class="adventure-badge is-warning">미연결 · 자유 전투</span><?php endif; elseif(in_array($tab,['clues','outcomes'],true)): ?><?= $escape($regionNames[$entry['region']]??'삭제된 지역') ?><?php elseif($tab==='recipes'): ?>성공 <?= (int)($entry['successRate']??100) ?>% · 실패 시 <?= ($entry['consumeOnFailure']??true)?'소모':'보존' ?><?php else: ?>기준 <?= $escape($entry['stat']) ?><?php endif; ?></td>
<td><div class="adventure-row-actions"><a href="/admin/adventure?tab=<?= $tab ?>&amp;edit=<?= $escape($id) ?>">편집</a><form method="post" data-confirm="이 항목을 삭제할까요?"><?php $formFields('delete',$id); ?><input type="hidden" name="kind" value="<?= $tab ?>"><button class="adventure-delete">삭제</button></form></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php if(!$entries): ?><div class="adventure-empty">표시할 항목이 없습니다. 새 항목을 등록하거나 검색 조건을 바꿔 주세요.</div><?php endif; ?></section>
<?php endif; ?></main></div><script src="/assets/js/admin/adventure-editor.js?v=20261015-4" defer></script></body></html>
