<?php
declare(strict_types=1);
$tabs=['overview'=>'운영 현황','map'=>'맵·지역 연결','outcomes'=>'탐색 결과','clues'=>'조사 지점','monsters'=>'몬스터','groups'=>'몬스터 무리','recipes'=>'조합법','skills'=>'스킬','skillItems'=>'스킬 아이템','stats'=>'전투 규칙','parties'=>'파티','sheet'=>'시트 일괄 등록'];
$tab=(string)($_GET['tab']??$_GET['edit_kind']??$_POST['kind']??'overview');
if(!isset($tabs[$tab]))$tab='overview';
$regions=namyu_explore_regions(true);
$regionNames=array_column($regions,'name','id');
$entryKinds=['clues','monsters','groups','recipes','skills','skillItems','outcomes'];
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
$summary=static function(array $entry,string $kind)use($itemNames,$config):string{
    return match($kind){
        'monsters'=>'체력 '.$entry['hp'].' · 공격 '.$entry['attack'].' · 방어 '.($entry['defense']??0).' · 민첩 '.($entry['agility']??0),
        'skillItems'=>($itemNames[$entry['item']]??'삭제된 아이템').' · '.namyu_skill_describe($entry,0),
        'groups'=>implode(' + ',array_map(static fn($member)=>($config['monsters'][$member['monster']]['name']??'삭제된 몬스터').' ×'.$member['count'],$entry['members']??[])),
        'recipes'=>($itemNames[$entry['material']]??'삭제된 재료').' × '.$entry['quantity'].' → '.($itemNames[$entry['result']]??'삭제된 결과').' × '.$entry['output'],
        'skills'=>($entry['effect']==='heal'?'회복':'피해').' · '.$entry['formula'].' · 마력 '.$entry['manaCost'].' / 체력 '.($entry['healthCost']??0),
        'outcomes'=>mb_substr($entry['text']??'',0,70).' · 가중치 '.($entry['weight']??1),
        'clues'=>'성공률 '.($entry['successRate']??100).'% · '.(($entry['uses']??0)>0?'출정당 '.$entry['uses'].'회':'횟수 제한 없음').(($entry['trapDamage']??0)>0?' · 함정 '.$entry['trapDamage']:'').(($entry['failMonster']??'')!==''?' · 실패 시 몬스터':'').' · '.mb_substr($entry['text']??'',0,40),
        default=>mb_substr($entry['text']??'',0,70),
    };
};
?>
<!doctype html><html lang="ko"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>조사 · 조합 · 전투 관리</title>
<link rel="stylesheet" href="/assets/css/core/base.css?v=20261015-3"><link rel="stylesheet" href="/assets/css/admin/admin.css?v=20261026-1"><link rel="stylesheet" href="/assets/css/admin/admin-adventure.css?v=20261015-4"><link rel="stylesheet" href="/assets/css/feature/adventure-map.css?v=20261015-3"></head>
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
<?php $unlinked=count(array_filter($config['monsters']??[],static fn($entry)=>empty($entry['regions'])));if($unlinked): ?><p class="adventure-notice">지역 미연결 몬스터 <?= $unlinked ?>종은 무리에 넣지 않으면 전투에 나오지 않습니다. <a href="/admin/adventure?tab=monsters">출현 지역 연결하기</a></p><?php endif; ?>
<?php elseif($tab==='parties'): require __DIR__.'/admin-parties.php'; ?>
<?php elseif($tab==='sheet'): $sheetCounts=$_SESSION['sheet_counts']??null; unset($_SESSION['sheet_counts']); ?>
<section class="adventure-admin-panel adventure-edit-panel"><div class="adventure-section-heading"><div><h2>시트 일괄 등록</h2><p>챕터별 지역, 탐색 결과, 조사 지점을 엑셀·구글 시트에서 작성해 CSV로 한 번에 올립니다.</p></div></div>
<?php if($sheetCounts): ?><p class="admin-alert success" role="status">반영했습니다 · 지역 <?= (int)$sheetCounts['지역'] ?>줄 · 탐색결과 <?= (int)$sheetCounts['탐색결과'] ?>줄 · 조사지점 <?= (int)$sheetCounts['조사지점'] ?>줄</p><?php endif; ?>
<?php if($sheetErrors): ?><div class="admin-alert error" role="alert"><?php foreach($sheetErrors as $line): ?><p><?= $escape($line) ?></p><?php endforeach; ?></div><?php endif; ?>
<p><a class="adventure-link-button" href="/admin/adventure?tab=sheet&amp;download=current">현재 내용 내려받기 (CSV)</a> <a class="adventure-link-button" href="/admin/adventure?tab=sheet&amp;download=sample">예시 양식 내려받기</a></p>
<form method="post" enctype="multipart/form-data" class="adventure-edit-form"><input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>"><input type="hidden" name="kind" value="sheet"><input type="hidden" name="action" value="import"><label>CSV 파일 (UTF-8 또는 엑셀 기본 CSV)<input type="file" name="sheet_file" accept=".csv,text/csv" required></label><button>시트 반영</button></form>
<div class="adventure-table-wrap"><table><thead><tr><th>종류</th><th>쓰는 열</th><th>설명</th></tr></thead><tbody>
<tr><td>지역</td><td>챕터, 지역, 내용, 전투확률</td><td>지역이 없으면 새로 만들고, 있으면 챕터·전투확률(0~100, 비우면 탐색 결과의 몬스터 설정을 따름)과 내용(지역 설명)을 고칩니다.</td></tr>
<tr><td>탐색결과</td><td>지역, 이름, 내용, 가중치, 보상재화, 보상아이템, 보상수량, 몬스터</td><td>탐색할 때 나오는 결과입니다. 몬스터는 그 지역에 연결된 몬스터 이름이어야 합니다.</td></tr>
<tr><td>조사지점</td><td>지역, 이름, 내용, 성공률, 출정당횟수, 보상재화, 보상아이템, 보상수량, 실패문구, 함정피해, 몬스터</td><td>내용은 성공 시 문구, 몬스터는 실패 시 출현 몬스터입니다.</td></tr>
</tbody></table></div>
<p>같은 지역에 같은 이름이 있으면 수정하고, 없으면 새로 등록합니다. 시트에 없는 항목은 지우지 않습니다. 아이템·몬스터는 이름으로 찾으며, 오류가 한 줄이라도 있으면 아무것도 반영하지 않고 오류 줄을 알려 줍니다.</p></section>
<?php elseif($tab==='stats'): ?><section class="adventure-admin-panel adventure-edit-panel"><?php require __DIR__.'/adventure-settings-form.php'; ?></section>
<?php elseif($tab==='map'): ?>
<section class="adventure-admin-panel"><div class="adventure-section-heading"><div><h2>맵·지역 배치</h2><p>지역을 드래그하여 옮긴 뒤 맵 배치를 저장하세요. 공개 맵에서는 지역을 선택하여 탐색합니다.</p></div><a href="/admin/explore?new=1">지역 추가</a></div>
<?php $mapRegions=$regions;require __DIR__.'/../explore/adventure-map.php'; ?>
<form method="post" enctype="multipart/form-data" class="adventure-edit-form"><?php $formFields('save'); ?><input type="hidden" name="kind" value="map"><input type="hidden" name="mapImage" value="<?= $escape($config['map']['image']??'') ?>"><label>지도 배경 이미지<input type="file" name="map_image" accept="image/png,image/jpeg,image/webp,image/gif"></label>
<div class="adventure-table-wrap"><table><thead><tr><th>지역</th><th>챕터</th><th>전투 확률 (%)</th><th>가로 위치 (%)</th><th>세로 위치 (%)</th><th>지역 정보</th></tr></thead><tbody><?php foreach($regions as $index=>$region): $point=$config['map']['points'][$region['id']]??['x'=>20+($index%3)*30,'y'=>25+intdiv($index,3)*25]; ?><tr><td><?= $escape($region['name']) ?></td><?php $rules=namyu_region_rules($config,(int)$region['id']); ?><td><input aria-label="<?= $escape($region['name'].' 챕터') ?>" name="rules[<?= (int)$region['id'] ?>][chapter]" maxlength="60" value="<?= $escape($rules['chapter']) ?>" placeholder="예: 1장"></td><td><input aria-label="<?= $escape($region['name'].' 전투 확률') ?>" type="number" name="rules[<?= (int)$region['id'] ?>][battleRate]" min="0" max="100" value="<?= $rules['battleRate']??'' ?>" placeholder="결과 설정 따름"></td><?php foreach(['x','y'] as $axis): ?><td><input aria-label="<?= $escape($region['name'].' '.$axis) ?>" type="number" name="points[<?= (int)$region['id'] ?>][<?= $axis ?>]" min="5" max="95" step="0.1" value="<?= max(5,min(95,(float)$point[$axis])) ?>" required></td><?php endforeach; ?><td><a href="/admin/explore?edit=<?= (int)$region['id'] ?>">지역 편집</a></td></tr><?php endforeach; ?></tbody></table></div><p>전투 확률을 입력하면 탐색할 때마다 그 확률로 이 지역에 연결된 몬스터 중 하나와 전투하고, 아니면 몬스터가 없는 탐색 결과 중에서 뽑습니다. 비워 두면 탐색 결과마다 지정한 조우 몬스터를 그대로 따릅니다.</p><button>맵 배치·지역 규칙 저장</button></form></section>
<?php elseif($showForm): $kind=$tab;$label=$tabs[$tab]; ?>
<section class="adventure-admin-panel adventure-edit-panel"><div class="adventure-section-heading"><h2><?= $escape($label) ?> <?= $editingId!==''?'편집':'등록' ?></h2><a href="/admin/adventure?tab=<?= $tab ?>">목록으로</a></div><?php require __DIR__.'/adventure-entry-form.php'; ?></section>
<?php else: ?>
<?php if($tab==='skillItems'): $skillRules=namyu_skill_rules($config); ?><section class="adventure-admin-panel"><form method="post" class="adventure-filter"><input type="hidden" name="csrf_token" value="<?= $escape(namyu_csrf_token()) ?>"><input type="hidden" name="kind" value="skillRules"><input type="hidden" name="action" value="save"><label>캐릭터당 장착 칸 <input type="number" name="slots" min="1" max="10" value="<?= $skillRules['slots'] ?>"></label><label>최대 강화 단계 <input type="number" name="maxLevel" min="0" max="20" value="<?= $skillRules['maxLevel'] ?>"></label><button>장착·강화 규칙 저장</button></form><p>기존 아이템을 골라 스킬 효과를 붙입니다. 캐릭터가 그 아이템을 1개 이상 가지고 있으면 <a href="/skills">스킬 장착·강화</a> 화면에서 장착하고 강화할 수 있습니다. 패시브는 장착하면 항상 적용되고, 액티브는 혼자 전투에서 한 턴을 써서 발동합니다.</p></section><?php endif; ?>
<section class="adventure-admin-panel"><div class="adventure-section-heading"><div><h2><?= $escape($tabs[$tab]) ?> 목록</h2><p>총 <?= count($config[$tab]??[]) ?>개 · 검색 결과 <?= count($entries) ?>개</p></div><a class="adventure-link-button" href="/admin/adventure?tab=<?= $tab ?>&amp;new=1&amp;region=<?= $regionFilter ?>">+ <?= $escape($tabs[$tab]) ?> 등록</a></div>
<form method="get" class="adventure-filter"><input type="hidden" name="tab" value="<?= $escape($tab) ?>"><input name="q" aria-label="이름 검색" placeholder="이름으로 검색" maxlength="80" value="<?= $escape($query) ?>"><?php if(in_array($tab,['clues','monsters','groups','outcomes'],true)): ?><select name="region" aria-label="지역 필터"><option value="0">전체 지역</option><?php foreach($regionNames as $id=>$name): ?><option value="<?= (int)$id ?>" <?= (int)$id===$regionFilter?'selected':'' ?>><?= $escape($name) ?></option><?php endforeach; ?></select><?php endif; ?><button>검색</button></form>
<div class="adventure-table-wrap"><table><thead><tr><th>이름</th><th>설정 요약</th><th><?= in_array($tab,['clues','monsters','groups','outcomes'],true)?'연결 지역':'운영 설정' ?></th><th>관리</th></tr></thead><tbody><?php foreach($entries as $id=>$entry): ?>
<tr><td><?php if($tab==='monsters'&&!empty($entry['image'])): ?><img class="adventure-monster-thumb" src="<?= $escape($entry['image']) ?>" alt=""><?php endif; ?><a href="/admin/adventure?tab=<?= $tab ?>&amp;edit=<?= $escape($id) ?>"><strong><?= $escape($entry['name']) ?></strong></a></td><td><?= $escape($summary($entry,$tab)) ?><?php if($tab==='monsters'): ?><small>보상 <?= (int)$entry['reward'] ?> · <?= $escape($itemNames[$entry['rewardItem']??0]??'아이템 없음') ?><?php if(!empty($entry['rewardItem'])): ?> × <?= (int)$entry['rewardQuantity'] ?> (<?= (int)$entry['dropRate'] ?>%)<?php endif; ?></small><?php endif; ?></td><td>
<?php if(in_array($tab,['monsters','groups'],true)): foreach($entry['regions']??[] as $region): ?><span class="adventure-badge"><?= $escape($regionNames[$region]??'삭제된 지역') ?></span><?php endforeach; if(empty($entry['regions'])): ?><span class="adventure-badge is-warning">미연결 · 단독 출현 없음</span><?php endif; elseif(in_array($tab,['clues','outcomes'],true)): ?><?= $escape($regionNames[$entry['region']]??'삭제된 지역') ?><?php elseif($tab==='skillItems'): ?><?= $escape(namyu_skill_effects()[$entry['effect']]['family']??'') ?> · <?= (namyu_skill_effects()[$entry['effect']]['kind']??'')==='active'?'액티브':'패시브' ?><?php elseif($tab==='recipes'): ?>성공 <?= (int)($entry['successRate']??100) ?>% · 실패 시 <?= ($entry['consumeOnFailure']??true)?'소모':'보존' ?><?php else: ?>기준 <?= $escape($entry['stat']) ?><?php endif; ?></td>
<td><div class="adventure-row-actions"><a href="/admin/adventure?tab=<?= $tab ?>&amp;edit=<?= $escape($id) ?>">편집</a><form method="post" data-confirm="이 항목을 삭제할까요?"><?php $formFields('delete',$id); ?><input type="hidden" name="kind" value="<?= $tab ?>"><button class="adventure-delete">삭제</button></form></div></td></tr>
<?php endforeach; ?></tbody></table></div><?php if(!$entries): ?><div class="adventure-empty">표시할 항목이 없습니다. 새 항목을 등록하거나 검색 조건을 바꿔 주세요.</div><?php endif; ?></section>
<?php endif; ?></main></div><script src="/assets/js/admin/adventure-editor.js?v=20261015-4" defer></script></body></html>
